<?php

namespace App\Auth;

use App\Enums\Role;
use App\Models\User;
use App\Support\Organization;
use EduKSX\Core\Accounts\PasskeyRequirement;
use EduKSX\Core\Auth\Passkeys;
use EduKSX\Core\Federation\AccountResolver;
use EduKSX\Core\Federation\EmergencyAccess;
use EduKSX\Core\Federation\EmergencyAccounts;
use EduKSX\Core\Federation\Identity;
use EduKSX\Core\Federation\IdentityLinks;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use InvalidArgumentException;
use LogicException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Kontomodell des Moduls für eduksx/core. Heute für die zwei Notfallkonten (KONZEPT-ANMELDUNG NK1 bis NK6): Ablauf, Protokoll
 * und Meldungen führt der Core mit `eduksx:notfallkonto`, hier steht nur das Speichern. Eine Anmeldung über einen Anbieter
 * gibt es noch nicht (#18); bis dahin entsteht über diesen Weg weder ein Konto noch eine Sitzung.
 */
final class Accounts implements AccountResolver, EmergencyAccounts
{
    public function find(string $accountId): ?User
    {
        return Str::isUuid($accountId) ? User::query()->find($accountId) : null;
    }

    public function findByLogin(string $login): ?User
    {
        return User::query()->where('email', Str::lower(trim($login)))->first();
    }

    public function isLocked(Authenticatable $account): bool
    {
        return ! self::user($account)->isActive();
    }

    public function isPrivileged(Authenticatable $account): bool
    {
        return self::user($account)->needsTwoFactor();
    }

    public function verifyPassword(Authenticatable $account, #[\SensitiveParameter] string $password): bool
    {
        return Hash::check($password, self::user($account)->password);
    }

    public function verifySecondFactor(Authenticatable $account, #[\SensitiveParameter] string $code): bool
    {
        return SecondFactor::check(self::user($account), $code);
    }

    public function provision(Identity $identity): ?Authenticatable
    {
        return null;
    }

    public function login(Request $request, Authenticatable $account, Identity $identity): Response
    {
        throw new LogicException('EduKSX-Time kennt noch keine Anmeldung über einen Anbieter.');
    }

    public function isEmergency(Authenticatable $account): bool
    {
        return self::user($account)->isEmergency();
    }

    public function isExternal(Authenticatable $account): bool
    {
        return false;
    }

    public function emergencyAccountsReady(): bool
    {
        return array_filter(EmergencyAccess::NUMBERS, fn (int $number): bool => EmergencyAccess::problem($this, $number) !== null) === [];
    }

    public function revokeLocalSessions(Authenticatable $except): void
    {
        $kept = User::query()->whereNotNull('emergency_number')->pluck('id')->push((string) $except->getAuthIdentifier());
        DB::table((string) config('session.table', 'sessions'))->whereNotNull('user_id')->whereNotIn('user_id', $kept)->delete();
    }

    /** @return iterable<string> */
    public function activeAccountIds(): iterable
    {
        return User::query()->whereNull('disabled_at')->orderBy('id')->pluck('id');
    }

    public function deactivate(string $accountId): void
    {
        DB::transaction(function () use ($accountId): void {
            $user = User::query()->lockForUpdate()->find($accountId);
            if ($user !== null && $user->isActive() && ! $user->isEmergency()) {
                self::lock($user);
            }
        });
    }

    public function emergencyAccount(int $number): ?User
    {
        return User::query()->where('organization_id', Organization::instanceId())->where('emergency_number', $number)->first();
    }

    public function storeEmergencyAccount(int $number, string $login, #[\SensitiveParameter] string $password, #[\SensitiveParameter] string $totpSecret, int $totpStep): User
    {
        if (! in_array($number, EmergencyAccess::NUMBERS, true)) {
            throw new InvalidArgumentException('Es gibt nur die Notfallkonten 1 und 2.');
        }
        $user = $this->emergencyAccount($number) ?? new User(['organization_id' => Organization::instanceId(), 'emergency_number' => $number]);
        // Die Rolle zählt bei einem Notfallkonto nicht (User::roleNames)
        $user->forceFill([
            'name' => EmergencyAccess::label($number), 'email' => $login, 'password' => $password, 'role' => Role::Reader,
            'two_factor_secret' => $totpSecret, 'two_factor_last_step' => $totpStep, 'two_factor_confirmed_at' => now(),
            'two_factor_recovery_codes' => null, 'passkey_notice_at' => null, 'disabled_at' => null,
        ])->save();
        Sessions::endEverywhere($user, null);
        SecondFactor::clear($user);

        return $user;
    }

    public function hasEmergencyCode(Authenticatable $account): bool
    {
        return self::user($account)->hasTotp();
    }

    public function lockEmergencyAccount(Authenticatable $account): void
    {
        self::lock(self::user($account));
    }

    public function removeEmergencyAccount(Authenticatable $account): void
    {
        $user = self::user($account);
        if (! $user->isEmergency()) {
            throw new InvalidArgumentException('Dieses Konto ist kein Notfallkonto.');
        }
        Sessions::end($user);
        Passkeys::forgetAccount($user->id);
        IdentityLinks::forgetAccount($user->id);
        PasskeyRequirement::forgetAccount($user->id);
        $user->delete();
    }

    private static function lock(User $user): void
    {
        $user->forceFill(['disabled_at' => now()])->save();
        Sessions::endEverywhere($user, null);
    }

    private static function user(Authenticatable $account): User
    {
        return $account instanceof User ? $account : throw new InvalidArgumentException('Unbekanntes Kontomodell.');
    }
}
