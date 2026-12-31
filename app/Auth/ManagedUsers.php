<?php

namespace App\Auth;

use App\Enums\RecoveryKind;
use App\Enums\Role;
use App\Models\AccountRecovery;
use App\Models\User;
use App\Support\CurrentUser;
use App\Support\Organization;
use DateTimeInterface;
use EduKSX\Core\Access\Abilities;
use EduKSX\Core\Accounts\ManagedAccount;
use EduKSX\Core\Accounts\ManagedAccounts;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Konten des Moduls für das Zurücksetzen des zweiten Faktors mit eduksx/core (KONZEPT-ANMELDUNG §3c, PP6). Benutzt, sobald ein
 * Mailserver und die Funktionsadresse eingerichtet sind, siehe {@see FactorResets}.
 */
final class ManagedUsers implements ManagedAccounts
{
    public function organizationId(Authenticatable $actor): string
    {
        return $actor instanceof User ? $actor->organization_id : Organization::instanceId();
    }

    public function isActive(Authenticatable $actor): bool
    {
        return $actor instanceof User && $actor->isActive() && ! $actor->isEmergency();
    }

    /** @return iterable<ManagedAccount> */
    public function accounts(?string $organizationId): iterable
    {
        return User::query()->where('organization_id', $organizationId)->whereNull('emergency_number')->orderBy('name')->get()->map(self::present(...));
    }

    public function hasRight(string $accountId, string $right, ?string $organizationId): bool
    {
        $user = self::user($accountId, $organizationId);

        return $user !== null && $this->isActive($user) && in_array($right, Abilities::forRoles([$user->role->value]), true);
    }

    public function account(string $accountId, ?string $organizationId): ?ManagedAccount
    {
        $user = self::user($accountId, $organizationId);

        return $user !== null ? self::present($user) : null;
    }

    public function compareRights(Authenticatable $actor, string $accountId): int
    {
        $user = Str::isUuid($accountId) ? User::query()->find($accountId) : null;

        return $actor instanceof User && $user !== null && ! $user->isEmergency() ? ($actor->role === Role::Admin ? 2 : 0) <=> self::rank($user) : -1;
    }

    public function isLastAdministrator(string $accountId, ?string $organizationId): bool
    {
        $ids = User::query()->where('organization_id', $organizationId)->where('role', Role::Admin)->whereNull('disabled_at')->whereNull('emergency_number')->lockForUpdate()->pluck('id');

        return $ids->count() === 1 && $ids->first() === strtolower($accountId);
    }

    public function lock(string $accountId, string $reason): void
    {
        $user = User::query()->findOrFail($accountId);
        $user->update(['disabled_at' => now(), 'access_changed_at' => now()]);
        Sessions::endEverywhere($user, null);
    }

    public function unlock(string $accountId): void
    {
        User::query()->findOrFail($accountId)->update(['disabled_at' => null, 'access_changed_at' => now()]);
    }

    public function clearSecondFactor(string $accountId): void
    {
        $user = User::query()->lockForUpdate()->findOrFail($accountId);
        Recovery::clearSecondFactor($user, null);
        if (CurrentUser::id() === null) {   // Befehl auf dem Server: sperrt für alle; sonst hält FactorResets die Personen fest
            Recovery::record($user, RecoveryKind::SecondFactor, null);
        }
    }

    public function verifyPassword(string $accountId, #[\SensitiveParameter] string $password): bool
    {
        return Hash::check($password, User::query()->findOrFail($accountId)->password);
    }

    public function passwordResetByLinkAt(string $accountId): ?DateTimeInterface
    {
        return AccountRecovery::query()->withoutGlobalScope('organization')->where('user_id', $accountId)->where('recovery_kind', RecoveryKind::Password)->latest('recovered_at')->first()?->recovered_at;
    }

    public function addressChangedByOtherAt(string $accountId): ?DateTimeInterface
    {
        return User::query()->find($accountId)?->email_changed_at;
    }

    private static function user(string $accountId, ?string $organizationId): ?User
    {
        return Str::isUuid($accountId) ? User::query()->where('organization_id', $organizationId)->find($accountId) : null;
    }

    private static function present(User $user): ManagedAccount
    {
        return new ManagedAccount($user->id, $user->organization_id, $user->name, $user->email, [$user->roleLabel()], ! $user->isActive(), null, $user->hasTwoFactor(), Recovery::isPrivileged($user), $user->isEmergency(), true);
    }

    /** Administration vor Leitung und Schulverwaltung vor Mitarbeitenden; es zählt der höchste Rang der letzten 7 Tage (ZF8). Bei gleichem Rang geht es nur auf dem Server (ZF2). */
    private static function rank(User $user): int
    {
        return match (true) {
            Recovery::wasAdministrator($user) => 2,
            Recovery::isPrivileged($user) => 1,
            default => 0,
        };
    }
}
