<?php

namespace App\Auth;

use App\Enums\RecoveryKind;
use App\Enums\Role;
use App\Models\AccountRecovery;
use App\Models\User;
use App\Support\CurrentUser;
use App\Support\MailDelivery;
use App\Support\Organization;
use DateTimeInterface;
use EduKSX\Core\Access\Abilities;
use EduKSX\Core\Accounts\AccountRank;
use EduKSX\Core\Accounts\ManagedAccount;
use EduKSX\Core\Accounts\PasskeyAccount;
use EduKSX\Core\Accounts\PasskeyAccounts;
use EduKSX\Core\Accounts\PasskeyRequirement;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Konten des Moduls für eduksx/core: Zurücksetzen des zweiten Faktors (KONZEPT-ANMELDUNG §3c, PP6), sobald ein Mailserver und die
 * Funktionsadresse eingerichtet sind ({@see FactorResets}), und Passkey-Pflicht (§3d, {@see PasskeyDuty}).
 */
final class ManagedUsers implements PasskeyAccounts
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

        return $actor instanceof User && $user !== null ? AccountRank::of($actor->id, Abilities::forRoles([$actor->role->value])) <=> self::rank($user) : -1;
    }

    public function isLastAdministrator(string $accountId, ?string $organizationId): bool
    {
        $ids = User::query()->where('organization_id', $organizationId)->where('role', Role::Admin)->whereNull('disabled_at')->whereNull('emergency_number')->lockForUpdate()->pluck('id');

        return $ids->count() === 1 && $ids->first() === strtolower($accountId);
    }

    public function lock(string $accountId, string $reason): void
    {
        $user = User::query()->findOrFail($accountId);
        $user->update(['disabled_at' => now(), 'access_changed_at' => now(), 'lock_reason' => $reason === PasskeyRequirement::LOCK_REASON ? $reason : null]);
        Sessions::endEverywhere($user, null);
        FactorResets::withdrawBy($user);
        AdminRequests::withdrawBy($user);
    }

    public function unlock(string $accountId): void
    {
        User::query()->findOrFail($accountId)->update(['disabled_at' => null, 'access_changed_at' => now(), 'lock_reason' => null]);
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
        $user = User::query()->find($accountId);
        if ($user !== null && $user->last_login_on === null) {
            // Nie benutzt: Link und Postfach zusammen genügen. Wurde die Adresse inzwischen geändert, braucht es den Code der Administration
            return $user->email_changed_at !== null ? now() : null;
        }

        return AccountRecovery::query()->withoutGlobalScope('organization')->where('user_id', $accountId)->where('recovery_kind', RecoveryKind::Password)->latest('recovered_at')->first()?->recovered_at;
    }

    public function addressChangedByOtherAt(string $accountId): ?DateTimeInterface
    {
        $user = User::query()->find($accountId);

        return $user !== null ? self::addressChangedAt($user) : null;
    }

    public function passkeyAccount(string $accountId): ?PasskeyAccount
    {
        $user = Str::isUuid($accountId) ? User::query()->find($accountId) : null;

        return $user !== null ? self::duty($user) : null;
    }

    /** @return iterable<PasskeyAccount> */
    public function passkeyAccounts(): iterable
    {
        foreach (User::query()->orderBy('id')->lazy() as $user) {
            yield self::duty($user);
        }
    }

    public function verifyCode(string $accountId, #[\SensitiveParameter] string $code): bool
    {
        return SecondFactor::check(User::query()->findOrFail($accountId), $code, allowRecovery: false);
    }

    /** Der Core ruft es nur auf, wenn das Konto einen Passkey hat; damit ist auch ein Zurücksetzen erledigt. */
    public function forgetCode(string $accountId): void
    {
        User::query()->findOrFail($accountId)->forceFill(['two_factor_secret' => null, 'two_factor_confirmed_at' => null, 'two_factor_last_step' => null, 'factor_link_required_at' => null])->save();
    }

    /** @return list<string> */
    public function recoveryCodes(string $accountId): array
    {
        return User::query()->findOrFail($accountId)->two_factor_recovery_codes ?? [];
    }

    public function storeRecoveryCodes(string $accountId, array $hashes): void
    {
        User::query()->findOrFail($accountId)->forceFill(['two_factor_recovery_codes' => $hashes])->save();
    }

    public function setPassword(string $accountId, #[\SensitiveParameter] string $password): void
    {
        $user = User::query()->findOrFail($accountId);
        $user->update(['password' => $password]);
        MailDelivery::notify($user, 'password_changed');
    }

    public function endSessions(string $accountId): void
    {
        Sessions::endEverywhere(User::query()->findOrFail($accountId), null);
    }

    /** Alle Konten der Schule sind von der Administration angelegt; eine Personengruppe führt das Modul nicht (PP1). */
    private static function duty(User $user): PasskeyAccount
    {
        return new PasskeyAccount($user->id, $user->organization_id, $user->trustedEmail(), [], false, self::rank($user) > AccountRank::NORMAL, $user->role === Role::Admin && ! $user->isEmergency(),
            $user->isEmergency(), ! $user->isActive(), $user->hasTotp() ? $user->two_factor_confirmed_at : null, self::addressChangedAt($user), $user->created_at, unlockedAt: $user->access_changed_at, privilegedSince: $user->role_changed_at);
    }

    /** Vor der ersten Anmeldung ist eine geänderte Adresse eine Korrektur, siehe {@see Recovery::assertAddressSettled()}. */
    private static function addressChangedAt(User $user): ?DateTimeInterface
    {
        return $user->last_login_on !== null ? $user->email_changed_at : null;
    }

    private static function user(string $accountId, ?string $organizationId): ?User
    {
        return Str::isUuid($accountId) ? User::query()->where('organization_id', $organizationId)->find($accountId) : null;
    }

    private static function present(User $user): ManagedAccount
    {
        return new ManagedAccount($user->id, $user->organization_id, $user->name, $user->trustedEmail(), [$user->roleLabel()], ! $user->isActive(), $user->lock_reason, $user->hasTwoFactor(), self::rank($user) > AccountRank::NORMAL, $user->isEmergency(), true);
    }

    /** Rang nach ZF8: höchster der letzten 7 Tage aus dem, was der Core führt, und den Rechten des Moduls. */
    private static function rank(User $user): int
    {
        if ($user->isEmergency()) {
            return AccountRank::PLATFORM;
        }

        return max(AccountRank::of($user->id, Abilities::forRoles([$user->role->value])), match (true) {
            Recovery::wasAdministrator($user) => AccountRank::MANAGEMENT,
            Recovery::isPrivileged($user) => AccountRank::PROTECTED,
            default => AccountRank::NORMAL,
        });
    }
}
