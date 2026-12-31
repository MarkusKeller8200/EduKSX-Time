<?php

namespace App\Auth;

use App\Enums\RecoveryKind;
use App\Enums\Role;
use App\Models\AccountRecovery;
use App\Models\AdminRequest;
use App\Models\User;
use App\Support\MailDelivery;
use EduKSX\Core\Auth\LocalLogin;
use EduKSX\Core\Data\Actor;
use EduKSX\Core\Problem\ProblemException;
use Illuminate\Support\Facades\DB;

/**
 * Die Rolle «Administration» erteilen zwei Personen (Auflage 32, KONZEPT-ROLLEN VM5, MX22): Eine beantragt, eine andere
 * bestätigt. Sonst schaffte sich eine einzelne Person mit einem Zweitkonto die zweite Person selbst. Wer die Rolle erhält, hat
 * den zweiten Faktor schon selbst eingerichtet. Ohne zweite Person geht es nur auf dem Server (time:admin-anlegen).
 */
final class AdminRequests
{
    private const VALID_DAYS = 7;

    /** So lange hat, wer bestätigt, die Rolle selbst schon (MX22). Auf dem Server erteilt gilt sie sofort. */
    private const CONFIRMER_DAYS = 7;

    /** Das Konto muss dabei gesperrt sein (lockForUpdate). */
    public static function request(User $user, User $by): void
    {
        if (! $user->isActive()) {
            self::refuse('Dieses Konto ist gesperrt.');
        }
        self::forget($user, onlyInvalid: true);
        if (AdminRequest::query()->where('user_id', $user->id)->exists()) {
            self::refuse('Für dieses Konto wartet schon ein Antrag auf die zweite Person.');
        }
        if (Recovery::hasTouchedLogin($user, $by)) {
            self::refuse('Sie haben in den letzten 7 Tagen das Passwort zurückgesetzt oder die E-Mail geändert. Bitte eine andere Person der Administration fragen oder nach 7 Tagen nochmals versuchen.');
        }
        AdminRequest::query()->create(['user_id' => $user->id, 'requested_by_id' => $by->id, 'access_version' => self::version($user), 'expires_at' => now()->addDays(self::VALID_DAYS)]);
        self::log('account.admin_requested', $user, $by);
    }

    public static function confirm(string $id, User $by): User
    {
        return DB::transaction(function () use ($id, $by): User {
            $request = AdminRequest::query()->findOrFail($id);
            // zuerst die Konten sperren, wie beim Ändern und Sperren, und in fester Reihenfolge; danach den Antrag nochmals lesen
            $users = User::query()->inOrganization()->whereIn('id', [$request->user_id, $request->requested_by_id, $by->id])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $request = AdminRequest::query()->lockForUpdate()->findOrFail($id);
            $user = $users->get($request->user_id);
            $requester = $users->get($request->requested_by_id);
            $confirmer = $users->get($by->id);
            if ($by->id === $request->requested_by_id || $by->id === $request->user_id) {
                throw new ProblemException(409, 'second_person_required', 'Bestätigen muss eine andere Person der Administration.');
            }
            if ($confirmer === null || ! self::isAdministrator($confirmer) || Recovery::isNewAdministrator($confirmer, self::CONFIRMER_DAYS * 24)) {
                throw new ProblemException(409, 'second_person_required', 'Bestätigen kann nur, wer die Rolle «Administration» selbst seit mindestens 7 Tagen hat.');
            }
            if ($user === null || $requester === null || ! self::isAdministrator($requester) || ! self::isValid($request, $user)) {
                self::refuse('Der Antrag gilt nicht mehr, weil er abgelaufen ist oder das Konto seither geändert wurde. Bitte ablehnen und neu beantragen.');
            }
            if (Recovery::hasTouchedLogin($user, $confirmer)) {
                throw new ProblemException(409, 'second_person_required', 'Sie haben in den letzten 7 Tagen das Passwort dieses Kontos zurückgesetzt oder die E-Mail geändert. Bestätigen muss eine andere Person.');
            }
            if (! $user->hasTwoFactor()) {
                self::refuse('Diese Person hat noch keinen zweiten Faktor. Bitte erst bestätigen, wenn sie ihn eingerichtet hat.');
            }
            $request->delete();
            self::grant($user);
            Recovery::record($user, RecoveryKind::AdminGranted, $by);
            self::log('account.role_changed', $user, $by, ['role' => Role::Admin->value, 'requested_by' => $requester->id]);

            return $user;
        });
    }

    /** Ablehnen oder als beantragende Person zurückziehen. */
    public static function reject(string $id, User $by): void
    {
        DB::transaction(function () use ($id, $by): void {
            $request = AdminRequest::query()->with('user')->findOrFail($id);
            User::query()->whereKey($request->user_id)->lockForUpdate()->value('id');
            $request->delete();
            self::log('account.admin_rejected', $request->user, $by);
        });
    }

    /** Rolle setzen und alles beenden, was unter der bisherigen Rolle begonnen hat. Das Konto muss gesperrt sein. */
    public static function grant(User $user): void
    {
        $user->update(['role' => Role::Admin, 'access_changed_at' => now(), 'role_changed_at' => now()]);
        self::forget($user);
        FactorResets::withdrawBy($user);
        Sessions::endEverywhere($user, null);
        MailDelivery::notify($user, 'admin_granted');
    }

    /** Anträge für dieses Konto löschen; mit `$onlyInvalid` nur, was nicht mehr gilt. */
    public static function forget(User $user, bool $onlyInvalid = false): void
    {
        AdminRequest::query()->where('user_id', $user->id)->get()
            ->reject(fn (AdminRequest $request): bool => $onlyInvalid && self::isValid($request, $user))->each->delete();
    }

    /** Wer gesperrt wird oder die Rolle verliert, hat keinen Antrag mehr offen. */
    public static function withdrawBy(User $user): void
    {
        AdminRequest::query()->where('requested_by_id', $user->id)->get()->each->delete();
        self::forget($user);
    }

    /** @return list<array<string, mixed>> */
    public static function pending(User $me): array
    {
        return array_values(AdminRequest::query()->with(['user', 'requestedBy'])->orderBy('created_at')->get()
            ->filter(fn (AdminRequest $request): bool => self::isValid($request, $request->user))
            ->map(fn (AdminRequest $request): array => [
                'id' => $request->id,
                'name' => $request->user->name,
                'email' => $request->user->email,
                'requested_by' => $request->requestedBy->name,
                'is_own' => $request->requested_by_id === $me->id,
                'is_created_by_requester' => $request->user->created_by_id === $request->requested_by_id,
                'has_two_factor' => $request->user->hasTwoFactor(),
                'last_login_on' => $request->user->last_login_on !== null ? substr($request->user->last_login_on, 0, 10) : null,
                'expires_at' => $request->expires_at->toDateString(),
            ])->all());
    }

    /**
     * Ein Eingriff in Passwort, E-Mail, Rolle oder Sperre beendet den Antrag. Der Link für den zweiten Faktor nicht: Ihn braucht
     * es oft gerade für diese Rolle, und er wirkt nur mit dem Passwort bzw. dem Code der Person.
     */
    private static function isValid(AdminRequest $request, User $user): bool
    {
        return $request->expires_at->isFuture() && $user->isActive() && $user->role !== Role::Admin && hash_equals($request->access_version, self::version($user))
            // UUID v7 sind nach der Zeit sortiert
            && ! AccountRecovery::query()->where('user_id', $user->id)->where('recovery_kind', '<>', RecoveryKind::SecondFactor)->where('id', '>', $request->id)->exists();
    }

    private static function isAdministrator(User $user): bool
    {
        return $user->isActive() && $user->role === Role::Admin;
    }

    private static function version(User $user): string
    {
        return hash('sha256', $user->access_changed_at?->getTimestamp().'|'.$user->email);
    }

    private static function refuse(string $text): never
    {
        throw new ProblemException(409, 'admin_request_refused', $text);
    }

    /** @param  array<string, mixed>  $details */
    private static function log(string $event, User $user, User $by, array $details = []): void
    {
        LocalLogin::log($event, $user->organization_id, new Actor('user', $by->id), ['user_id' => $user->id, ...$details]);
    }
}
