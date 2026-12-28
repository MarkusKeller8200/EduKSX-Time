<?php

namespace App\Http\Controllers\Api;

use App\Auth\Recovery;
use App\Auth\Sessions;
use App\Auth\SetupLink;
use App\Enums\RecoveryKind;
use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Http\Present;
use App\Models\User;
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
            $user = User::query()->create([...$data, 'organization_id' => $this->me()->organization_id, 'password' => Str::random(64)]);
            Recovery::record($user, RecoveryKind::Password, $this->me());
            if ($user->role === Role::Admin) {
                Recovery::record($user, RecoveryKind::AdminGranted, $this->me());
            }
            $this->log('account.created', $user);

            return $this->json([...Present::user($user), 'setup_link' => SetupLink::for($user)], 201, $user);
        });
    }

    public function update(Request $request, string $id): JsonResponse
    {
        return DB::transaction(function () use ($request, $id): JsonResponse {
            $user = $this->account($request, $id);
            $data = $this->validateUser($request, $user);
            if ($user->id === $this->me()->id && $data['role'] !== $user->role->value) {
                throw new ProblemException(409, 'own_account', 'Die eigene Rolle lässt sich nicht ändern.');
            }
            $isEmailChanged = $data['email'] !== $user->email;
            if ($isEmailChanged) {
                Recovery::assertAllowed($user, $this->me(), RecoveryKind::Password);
            }
            $roleChanged = $data['role'] !== $user->role->value;
            $isAdminRevoked = $roleChanged && $user->role === Role::Admin;
            $user->update($data);
            if ($isEmailChanged) {
                Recovery::record($user, RecoveryKind::Password, $this->me());
                $this->log('account.email_changed', $user);
            }
            if ($isAdminRevoked) {
                Recovery::record($user, RecoveryKind::AdminRevoked, $this->me());
            }
            if ($roleChanged && $user->role === Role::Admin) {
                Recovery::record($user, RecoveryKind::AdminGranted, $this->me());
            }
            if ($roleChanged) {
                Sessions::end($user);
                $this->log('account.role_changed', $user, ['role' => $data['role']]);
            }

            return $this->json(Present::user($user), 200, $user);
        });
    }

    /** Sperren beendet sofort alle Sitzungen und Geräte; entsperren gibt den Zugang mit dem alten Passwort frei. */
    public function setActive(Request $request, string $id): JsonResponse
    {
        $data = $request->validate(['is_active' => ['required', 'boolean']]);

        return DB::transaction(function () use ($request, $id, $data): JsonResponse {
            $user = $this->account($request, $id);
            if ($user->id === $this->me()->id) {
                throw new ProblemException(409, 'own_account', 'Das eigene Konto lässt sich nicht sperren.');
            }
            $user->update(['disabled_at' => $data['is_active'] ? null : now()]);
            if (! $data['is_active']) {
                Sessions::endEverywhere($user, $this->me());
                Recovery::invalidateLinks($user, $this->me());
            }
            $this->log($data['is_active'] ? 'account.enabled' : 'account.disabled', $user);

            return $this->json(Present::user($user), 200, $user);
        });
    }

    /** Neuer Einrichtungslink, z. B. nach einem vergessenen Passwort. */
    public function setupLink(Request $request, string $id): JsonResponse
    {
        return DB::transaction(function () use ($request, $id): JsonResponse {
            $user = $this->account($request, $id);
            Recovery::assertAllowed($user, $this->me(), RecoveryKind::Password);
            Recovery::record($user, RecoveryKind::Password, $this->me());
            $this->log('account.setup_link', $user);

            return $this->json(['setup_link' => SetupLink::for($user)]);
        });
    }

    /** Link zum Einrichten des zweiten Faktors; wirkt nur zusammen mit dem Passwort der Person (ZF5). */
    public function twoFactorLink(Request $request, string $id): JsonResponse
    {
        return DB::transaction(function () use ($request, $id): JsonResponse {
            $user = $this->account($request, $id);
            if ($user->hasTwoFactor()) {
                throw new ProblemException(409, 'already_set_up', 'Dieses Konto hat schon einen zweiten Faktor. Bitte zuerst zurücksetzen.');
            }
            Recovery::assertAllowed($user, $this->me(), RecoveryKind::SecondFactor);
            Recovery::record($user, RecoveryKind::SecondFactor, $this->me());
            $this->log('mfa.setup_link', $user);

            return $this->json(['two_factor_link' => SetupLink::forSecondFactor($user)]);
        });
    }

    /** Zweiten Faktor zurücksetzen (KONZEPT-ANMELDUNG §3c): nie für das eigene oder ein gleichrangiges Konto. */
    public function resetTwoFactor(Request $request, string $id): JsonResponse
    {
        return DB::transaction(function () use ($request, $id): JsonResponse {
            $user = $this->account($request, $id);
            if ($user->id === $this->me()->id || $user->role === Role::Admin) {
                throw new ProblemException(409, 'server_only', 'Für dieses Konto geht das nur auf dem Server: php artisan time:zweiten-faktor-zuruecksetzen');
            }
            Recovery::assertAllowed($user, $this->me(), RecoveryKind::SecondFactor);
            Recovery::resetSecondFactor($user, $this->me());
            $this->log('mfa.reset', $user);

            return $this->json([...Present::user($user), 'two_factor_link' => SetupLink::forSecondFactor($user)], 200, $user);
        });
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
        $request->merge(['email' => Str::lower(trim((string) $request->input('email')))]);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'string', 'email', 'max:254', Rule::unique('users', 'email')->ignore($user?->id)],
            'role' => ['required', Rule::enum(Role::class)],
        ]);

        return ['name' => $data['name'], 'email' => $data['email'], 'role' => $data['role']];
    }

    /** @param  array<string, mixed>  $details */
    private function log(string $event, User $user, array $details = []): void
    {
        LocalLogin::log($event, $user->organization_id, new Actor('user', $this->me()->id), ['user_id' => $user->id, ...$details]);
    }
}
