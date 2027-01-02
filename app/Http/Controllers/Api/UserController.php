<?php

namespace App\Http\Controllers\Api;

use App\Auth\AddressChange;
use App\Auth\AdminRequests;
use App\Auth\FactorResets;
use App\Auth\PasskeyDuty;
use App\Auth\Recovery;
use App\Auth\Sessions;
use App\Auth\SetupLink;
use App\Enums\RecoveryKind;
use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Http\Present;
use App\Models\User;
use App\Support\MailDelivery;
use App\Time\LocalTime;
use Carbon\CarbonImmutable;
use EduKSX\Core\Accounts\AccountManagement;
use EduKSX\Core\Accounts\PasskeyExceptions;
use EduKSX\Core\Accounts\RequestCheck;
use EduKSX\Core\Auth\LocalLogin;
use EduKSX\Core\Data\Actor;
use EduKSX\Core\Http\CursorPagination;
use EduKSX\Core\Http\ETag;
use EduKSX\Core\Problem\ProblemException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Konten verwalten (Administration); jede Änderung verlangt eine frische Bestätigung mit dem zweiten Faktor. */
class UserController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        return $this->json(CursorPagination::paginate(User::query()->withPasskeyState()->inOrganization(), $request, ['name'], 'name', Present::user(...)));
    }

    public function store(Request $request): JsonResponse
    {
        return DB::transaction(function () use ($request): JsonResponse {
            $data = $this->validateUser($request);
            $isAdmin = $data['role'] === Role::Admin->value;
            // die Administration erteilt erst die zweite Person
            $user = User::query()->create([...$data, 'role' => $isAdmin ? Role::Reader : $data['role'], 'organization_id' => $this->me()->organization_id, 'password' => Str::random(64)]);
            Recovery::record($user, RecoveryKind::Password, $this->me());
            $this->log('account.created', $user);
            if ($isAdmin) {
                AdminRequests::request($user, $this->me());
            }

            return $this->json([...Present::user($user), 'setup_link' => SetupLink::for($user)], 201, $user);
        });
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $email = User::query()->inOrganization()->findOrFail($id)->email;
        if (self::email($request) !== $email) {
            $this->assertRequestChecked($request, $id);
        }

        return DB::transaction(function () use ($request, $id, $email): JsonResponse {
            $user = $this->account($request, $id);
            $data = $this->validateUser($request, $user);
            if ($user->id === $this->me()->id && $data['role'] !== $user->role->value) {
                throw new ProblemException(409, 'own_account', 'Die eigene Rolle lässt sich nicht ändern.');
            }
            $isAdminRequested = $data['role'] === Role::Admin->value && $user->role !== Role::Admin;
            if ($isAdminRequested) {
                $data['role'] = $user->role->value;   // erteilt erst die zweite Person
            }
            $isEmailChanged = $data['email'] !== $user->email;
            if ($isEmailChanged && $email !== $user->email) {
                throw new ProblemException(409, 'changed_meanwhile', 'Das Konto wurde gerade geändert. Bitte die Seite neu laden.');
            }
            if ($isEmailChanged) {
                $this->assertNotOpenAdministrator($user);
                Recovery::assertAllowed($user, $this->me(), RecoveryKind::Password);
            }
            $roleChanged = $data['role'] !== $user->role->value;
            $isAdminRevoked = $roleChanged && $user->role === Role::Admin;
            $previousEmail = $user->email;
            $isEmailRestored = $isEmailChanged && $data['email'] === $user->previous_email;
            $user->update([...$data, ...($roleChanged ? ['access_changed_at' => now(), 'role_changed_at' => now()] : []), ...($isEmailChanged ? AddressChange::attributes($user, $data['email'], $this->me()) : [])]);
            if ($isEmailChanged) {
                Recovery::record($user, RecoveryKind::Password, $this->me());
                $this->log('account.email_changed', $user);
                MailDelivery::notify($user, match (true) {
                    $isEmailRestored => 'email_restored',
                    $user->previous_email !== null => 'email_changed',
                    default => 'email_replaced',
                }, address: $isEmailRestored ? $user->email : ($user->previous_email ?? $previousEmail));
            }
            if ($isAdminRevoked) {
                Recovery::record($user, RecoveryKind::AdminRevoked, $this->me());
                FactorResets::withdrawBy($user);
                AdminRequests::withdrawBy($user);
            }
            if ($roleChanged) {
                Sessions::end($user);
                $this->log('account.role_changed', $user, ['role' => $data['role']]);
            }
            if ($isAdminRequested) {
                AdminRequests::request($user, $this->me());
            }

            return $this->json(Present::user($user), 200, $user);
        });
    }

    /** Sperren beendet sofort alle Sitzungen und Geräte; entsperren gibt den Zugang mit dem alten Passwort frei. */
    public function setActive(Request $request, string $id): JsonResponse
    {
        $data = $request->validate(['is_active' => ['required', 'boolean']]);
        if ($data['is_active']) {
            $this->assertRequestChecked($request, $id);
        }

        return DB::transaction(function () use ($request, $id, $data): JsonResponse {
            $user = $this->account($request, $id);
            if ($user->id === $this->me()->id) {
                throw new ProblemException(409, 'own_account', 'Das eigene Konto lässt sich nicht sperren.');
            }
            $user->update(['disabled_at' => $data['is_active'] ? null : now(), 'access_changed_at' => now(), 'lock_reason' => null]);
            if (! $data['is_active']) {
                Sessions::endEverywhere($user, $this->me());
                FactorResets::withdrawBy($user);
                AdminRequests::withdrawBy($user);
            }
            $this->log($data['is_active'] ? 'account.enabled' : 'account.disabled', $user);

            return $this->json(Present::user($user), 200, $user);
        });
    }

    /** Neuer Einrichtungslink, z. B. nach einem vergessenen Passwort. */
    public function setupLink(Request $request, string $id): JsonResponse
    {
        $this->assertRequestChecked($request, $id);

        return DB::transaction(function () use ($request, $id): JsonResponse {
            $user = $this->account($request, $id);
            $this->assertNotOpenAdministrator($user);
            Recovery::assertAllowed($user, $this->me(), RecoveryKind::Password);
            Recovery::record($user, RecoveryKind::Password, $this->me());
            $this->log('account.setup_link', $user);
            MailDelivery::notify($user, 'password_link');

            return $this->json(['setup_link' => SetupLink::for($user)]);
        });
    }

    /**
     * Link zum ersten Einrichten des zweiten Faktors; wirkt nur zusammen mit dem Passwort der Person (ZF5). Mit Mailserver geht er
     * direkt an die Person, sonst wird er persönlich übergeben.
     */
    public function twoFactorLink(Request $request, string $id): JsonResponse
    {
        $this->assertRequestChecked($request, $id);

        return DB::transaction(function () use ($request, $id): JsonResponse {
            $user = $this->account($request, $id);
            if ($user->hasTwoFactor()) {
                throw new ProblemException(409, 'already_set_up', 'Dieses Konto hat schon einen zweiten Faktor. Bitte zuerst zurücksetzen.');
            }
            if (PasskeyDuty::applies($user)) {
                throw new ProblemException(409, 'sign_in_first', 'Die Person erhält den Link selbst per Mail, sobald sie sich mit dem Passwort anmeldet. Geht das nicht, bitte zurücksetzen.');
            }
            if ($user->role === Role::Admin) {
                throw new ProblemException(409, 'server_only', 'Für ein Konto der Administration geht das nur auf dem Server: php artisan time:zweiten-faktor-zuruecksetzen');
            }
            if (FactorResets::mustUseLink($user)) {
                // sonst ersetzte dieser Link den Code und die zweite Person
                if (FactorResets::byMail()) {
                    throw new ProblemException(409, 'reset_again', 'Der zweite Faktor wurde zurückgesetzt. Ist der Link aus der Mail abgelaufen, bitte nochmals zurücksetzen.');
                }
                $this->assertPersonalReset($user);
            }
            Recovery::assertAllowed($user, $this->me(), RecoveryKind::SecondFactor);
            Recovery::assertAddressSettled($user);
            Recovery::record($user, RecoveryKind::SecondFactor, $this->me());
            $this->log('mfa.setup_link', $user);
            $link = SetupLink::forSecondFactor($user);
            if (MailDelivery::isConfigured()) {
                MailDelivery::notify($user, 'factor_link', $link);
                $link = null;
            }

            return $this->json(['two_factor_link' => $link]);
        });
    }

    /** Zweiten Faktor zurücksetzen (KONZEPT-ANMELDUNG §3c): nie für das eigene oder ein gleichrangiges Konto. */
    public function resetTwoFactor(Request $request, FactorResets $resets, string $id): JsonResponse
    {
        $check = $request->validate(['check' => ['nullable', Rule::enum(RequestCheck::class)]])['check'] ?? null;
        if (FactorResets::byMail()) {
            $user = DB::transaction(function () use ($request, $id): User {
                $user = $this->account($request, $id);
                $this->assertLowerRank($user);

                return $user;
            });
            $result = $resets->request($request, $user, $this->me(), is_string($check) ? RequestCheck::from($check) : null);
            $user->refresh();

            return $this->json([...Present::user($user), 'reset_status' => $result['status'], 'reset_code' => $result['code'], 'two_factor_link' => null], 200, $user);
        }

        return DB::transaction(function () use ($request, $id): JsonResponse {
            $user = $this->account($request, $id);
            $this->assertLowerRank($user);
            $this->assertPersonalReset($user);
            if (PasskeyDuty::applies($user)) {
                throw new ProblemException(409, 'mail_missing', 'Unter der Passkey-Pflicht geht das Zurücksetzen nur mit Mailserver und Funktionsadresse. Bitte den Betrieb informieren.');
            }
            Recovery::assertAllowed($user, $this->me(), RecoveryKind::SecondFactor);
            Recovery::assertAddressSettled($user);
            Recovery::resetSecondFactor($user, $this->me());
            $this->log('mfa.reset', $user);

            return $this->json([...Present::user($user), 'reset_status' => 'issued', 'reset_code' => null, 'two_factor_link' => SetupLink::forSecondFactor($user)], 200, $user);
        });
    }

    /** Als zweite Person bestätigen; danach geht der Link an die betroffene Person. */
    public function confirmReset(Request $request, FactorResets $resets, string $id): JsonResponse
    {
        return $this->json(['reset_code' => $resets->confirm($request, $id, $this->me())]);
    }

    /** Antrag ablehnen oder zurückziehen. */
    public function rejectReset(Request $request, FactorResets $resets, string $id): JsonResponse
    {
        $resets->reject($request, $id, $this->me());

        return $this->noContent();
    }

    /** Befristete Ausnahme von der Passkey-Pflicht (PP7); einen Grund fragt das Modul absichtlich nicht. */
    public function grantException(Request $request, PasskeyExceptions $exceptions, string $id): JsonResponse
    {
        $days = (int) $request->validate(['days' => ['required', 'integer', 'min:1', 'max:'.PasskeyExceptions::MAX_DAYS]])['days'];
        $user = User::query()->inOrganization()->findOrFail($id);

        return $this->json(['exception_until' => LocalTime::dateOf($this->exception(fn (): CarbonImmutable => $exceptions->grant($request, $user->id, $days)))]);
    }

    public function endException(Request $request, PasskeyExceptions $exceptions, string $id): JsonResponse
    {
        $user = User::query()->inOrganization()->findOrFail($id);
        $this->exception(fn () => $exceptions->end($request, $user->id));

        return $this->noContent();
    }

    /**
     * @template T
     *
     * @param  \Closure(): T  $step
     * @return T
     */
    private function exception(\Closure $step): mixed
    {
        try {
            return $step();
        } catch (ValidationException $e) {
            throw new ProblemException(409, 'exception_refused', $e->validator->errors()->first());
        }
    }

    /** Neue E-Mail als andere Person der Administration bestätigen (Auflage 55); ab dann gehen Links dorthin. */
    public function confirmEmail(Request $request, string $id): JsonResponse
    {
        $this->assertRequestChecked($request, $id);

        return DB::transaction(function () use ($request, $id): JsonResponse {
            $user = $this->account($request, $id);
            AddressChange::confirmFor($user, $this->me());

            return $this->json(Present::user($user), 200, $user);
        });
    }

    /** Rolle «Administration» als zweite Person erteilen (Auflage 32). */
    public function confirmAdmin(string $id): JsonResponse
    {
        $user = AdminRequests::confirm($id, $this->me());

        return $this->json(Present::user($user), 200, $user);
    }

    public function rejectAdmin(string $id): JsonResponse
    {
        AdminRequests::reject($id, $this->me());

        return $this->noContent();
    }

    /**
     * Ab erhöhten Rechten gibt die handelnde Person an, wie sie die Anfrage geprüft hat (ZF11); der Core hält es fest. Ausserhalb der
     * Transaktion, damit auch eine Abweisung im Protokoll bleibt. Das eigene Konto braucht keine Prüfung.
     */
    private function assertRequestChecked(Request $request, string $id): void
    {
        $check = $request->validate(['check' => ['nullable', Rule::enum(RequestCheck::class)]])['check'] ?? null;
        $user = User::query()->inOrganization()->findOrFail($id);
        if ($user->id !== $this->me()->id) {
            app(AccountManagement::class)->requestChecked($request, $user->id, is_string($check) ? RequestCheck::from($check) : null);
        }
    }

    private static function email(Request $request): string
    {
        return Str::lower(trim((string) $request->input('email')));
    }

    /** Ohne zweiten Faktor gehörte ein Konto der Administration dem, der das Passwort setzt; das umginge die zweite Person. */
    private function assertNotOpenAdministrator(User $user): void
    {
        if ($user->role === Role::Admin && ! $user->hasTwoFactor()) {
            throw new ProblemException(409, 'server_only', 'Dieses Konto der Administration hat noch keinen zweiten Faktor. Einen neuen Link gibt es nur auf dem Server: php artisan time:admin-anlegen');
        }
    }

    private function assertLowerRank(User $user): void
    {
        if ($user->id === $this->me()->id || Recovery::wasAdministrator($user)) {
            throw new ProblemException(409, 'server_only', 'Für dieses Konto geht das nur auf dem Server: php artisan '.(FactorResets::byMail() ? 'eduksx:zweiter-faktor (zwei Personen, siehe docs/DEPLOY.md)' : 'time:zweiten-faktor-zuruecksetzen'));
        }
    }

    /** Ohne Mail an die Person und Funktionsadresse gibt es keine zweite Person; erhöhte Rechte brauchen dann den Server (PP6). */
    private function assertPersonalReset(User $user): void
    {
        if (Recovery::isPrivileged($user)) {
            throw new ProblemException(409, 'server_only', 'Dieses Konto hat oder hatte vor Kurzem erhöhte Rechte. Zurücksetzen geht hier nur mit Mailserver und Funktionsadresse, sonst auf dem Server: php artisan time:zweiten-faktor-zuruecksetzen');
        }
    }

    /** Mit Zeilensperre, damit gleichzeitige Eingriffe die Vier-Augen-Sperre nicht umgehen. */
    private function account(Request $request, string $id): User
    {
        $user = User::query()->inOrganization()->lockForUpdate()->findOrFail($id);
        ETag::requireMatch($request, $user);

        return $user;
    }

    /** @return array{name: string, email: string, role: string} */
    private function validateUser(Request $request, ?User $user = null): array
    {
        $request->merge(['email' => self::email($request)]);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'string', 'email', 'max:254', 'doesnt_end_with:@notfall.invalid', Rule::unique('users', 'email')->ignore($user?->id), Rule::unique('users', 'previous_email')->ignore($user?->id)],
            'role' => ['required', Rule::enum(Role::class)],
        ], ['email.doesnt_end_with' => 'Diese Adresse ist den Notfallkonten vorbehalten.']);

        return ['name' => $data['name'], 'email' => $data['email'], 'role' => $data['role']];
    }

    /** @param  array<string, mixed>  $details */
    private function log(string $event, User $user, array $details = []): void
    {
        LocalLogin::log($event, $user->organization_id, new Actor('user', $this->me()->id), ['user_id' => $user->id, ...$details]);
    }
}
