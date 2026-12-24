<?php

namespace App\Auth;

use App\Models\User;
use EduKSX\Core\Auth\LocalLogin;
use EduKSX\Core\Auth\RecoveryCodes;
use EduKSX\Core\Auth\StepUp;
use EduKSX\Core\Auth\Totp;
use EduKSX\Core\Data\Actor;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Zweiter Faktor (TOTP) der lokalen Konten mit den Bausteinen von eduksx/core: einrichten, prüfen, begrenzen. Pflicht
 * für alle Rechte über die eigenen Zeiten hinaus; Mitarbeitende können ihn freiwillig einrichten.
 */
final class SecondFactor
{
    /** Sitzung: in dieser Sitzung bestätigt. */
    private const CONFIRMED = 'auth.second_factor_at';

    /** Sitzung: Passwort war richtig, der zweite Schritt fehlt (Konto und Zeitpunkt). */
    private const PENDING = 'auth.pending';

    private const PENDING_SECONDS = 600;

    public static function confirmed(): bool
    {
        $request = request();

        return $request->hasSession() && $request->session()->has(self::CONFIRMED);
    }

    public static function begin(Request $request, User $user): void
    {
        $request->session()->put(self::PENDING, ['id' => $user->id, 'at' => now()->getTimestamp()]);
    }

    public static function pendingUser(Request $request): ?User
    {
        /** @var array{id: string, at: int}|null $pending */
        $pending = $request->session()->get(self::PENDING);
        if ($pending === null || now()->getTimestamp() - $pending['at'] > self::PENDING_SECONDS) {
            return null;
        }
        $user = User::query()->find($pending['id']);

        return $user?->isActive() ? $user : null;
    }

    /** Anmeldung abschliessen: neue Sitzungs-ID, Bestätigung merken, Protokoll. */
    public static function signIn(Request $request, User $user, bool $confirmed): void
    {
        $request->session()->forget(self::PENDING);
        Auth::guard('web')->login($user);
        $request->session()->regenerate();
        if ($confirmed) {
            self::confirm($request, $user);
        }
        $user->forceFill(['last_login_on' => now()->format('Y-m-d')])->saveQuietly();
        LocalLogin::log('login.succeeded', $user->organization_id, new Actor('user', $user->id));
    }

    public static function confirm(Request $request, User $user): void
    {
        $request->session()->put(self::CONFIRMED, now()->getTimestamp());
        StepUp::confirmed($request, false, $user->id);
    }

    /** Neuer, noch unbestätigter Schlüssel. */
    public static function start(User $user): string
    {
        $secret = Totp::secret();
        $user->forceFill(['two_factor_secret' => $secret, 'two_factor_confirmed_at' => null, 'two_factor_recovery_codes' => null, 'two_factor_last_step' => null])->save();

        return $secret;
    }

    /** @return list<string>|null Wiederherstellungscodes im Klartext (nur dieses eine Mal), null = Code falsch */
    public static function enable(User $user, string $code): ?array
    {
        if ($user->two_factor_secret === null || ! self::verifyTotp($user, $code)) {
            return null;
        }
        ['plain' => $plain, 'hashes' => $hashes] = RecoveryCodes::generate();
        $user->forceFill(['two_factor_confirmed_at' => now(), 'two_factor_recovery_codes' => $hashes])->save();
        LocalLogin::log('mfa.enabled', $user->organization_id, new Actor('user', $user->id));

        return $plain;
    }

    public static function check(User $user, string $code): bool
    {
        if (! $user->hasTwoFactor()) {
            return false;
        }
        if (self::verifyTotp($user, $code)) {
            return true;
        }
        $remaining = RecoveryCodes::use($code, $user->two_factor_recovery_codes ?? []);
        if ($remaining === null) {
            return false;
        }
        $user->forceFill(['two_factor_recovery_codes' => $remaining])->save();
        LocalLogin::log('mfa.recovery_used', $user->organization_id, new Actor('user', $user->id), ['remaining' => count($remaining)]);

        return true;
    }

    /** Sekunden bis zum nächsten Versuch: 5 in einer Minute, 10 in 15 Minuten je Konto. */
    public static function blockedFor(User $user): int
    {
        foreach (self::limits($user) as [$key, $max]) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                return max(1, RateLimiter::availableIn($key));
            }
        }

        return 0;
    }

    public static function failed(User $user): void
    {
        foreach (self::limits($user) as [$key, , $decay]) {
            RateLimiter::hit($key, $decay);
        }
        LocalLogin::log('login.failed', $user->organization_id, new Actor('user', $user->id), ['step' => 'totp']);
    }

    public static function clear(User $user): void
    {
        foreach (self::limits($user) as [$key]) {
            RateLimiter::clear($key);
        }
    }

    /** @return list<array{0: string, 1: int, 2: int}> */
    private static function limits(User $user): array
    {
        return [['time-2fa:'.$user->id, 5, 60], ['time-2fa-long:'.$user->id, 10, 900]];
    }

    private static function verifyTotp(User $user, string $code): bool
    {
        $step = Totp::verify((string) $user->two_factor_secret, $code, $user->two_factor_last_step);
        if ($step === null) {
            return false;
        }
        $user->forceFill(['two_factor_last_step' => $step])->save();

        return true;
    }
}
