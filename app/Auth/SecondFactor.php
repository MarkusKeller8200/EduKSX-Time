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
 * Zweiter Faktor der lokalen Konten mit den Bausteinen von eduksx/core: Passkey (PasskeyController) oder Code der
 * Authenticator-App (TOTP), dazu Wiederherstellungscodes. Pflicht für alle Rechte über die eigenen Zeiten hinaus;
 * Mitarbeitende können ihn freiwillig einrichten.
 */
final class SecondFactor
{
    /** Sitzung: in dieser Sitzung bestätigt. */
    private const CONFIRMED = 'auth.second_factor_at';

    /** Sitzung: Passwort war richtig, der zweite Schritt fehlt (Konto und Zeitpunkt). */
    private const PENDING = 'auth.pending';

    private const PENDING_SECONDS = 600;

    /** Zum Einrichten bleibt mehr Zeit, z. B. um eine Authenticator-App zu installieren. */
    private const ENROLL_SECONDS = 1800;

    public static function confirmed(): bool
    {
        $request = request();

        return $request->hasSession() && $request->session()->has(self::CONFIRMED);
    }

    /** `$mayEnroll` nur nach einem Link der Administration: Ein Passwort allein richtet keinen zweiten Faktor ein (ZF5). */
    public static function begin(Request $request, User $user, bool $mayEnroll = false): void
    {
        $request->session()->put(self::PENDING, ['id' => $user->id, 'at' => now()->getTimestamp(), 'may_enroll' => $mayEnroll]);
    }

    public static function pendingUser(Request $request): ?User
    {
        /** @var array{id: string, at: int, may_enroll: bool}|null $pending */
        $pending = $request->session()->get(self::PENDING);
        if ($pending === null || now()->getTimestamp() - $pending['at'] > ($pending['may_enroll'] ? self::ENROLL_SECONDS : self::PENDING_SECONDS)) {
            return null;
        }
        $user = User::query()->find($pending['id']);

        return $user?->isActive() ? $user : null;
    }

    /** Konto, das im ersten Schritt der Anmeldung einen zweiten Faktor einrichten darf; nie, wenn schon einer besteht. */
    public static function enrollingUser(Request $request): ?User
    {
        $user = self::pendingUser($request);

        return $user !== null && $request->session()->get(self::PENDING.'.may_enroll') === true && ! $user->hasTwoFactor() ? $user : null;
    }

    /**
     * Anmeldung abschliessen: neue Sitzungs-ID, Bestätigung merken, Protokoll. Mit einem Passkey hat eduksx/core die
     * Bestätigung und den Eintrag im Protokoll schon gesetzt.
     */
    public static function signIn(Request $request, User $user, bool $confirmed, bool $withPasskey = false): void
    {
        $request->session()->forget(self::PENDING);
        Auth::guard('web')->login($user);
        $request->session()->regenerate();
        if ($withPasskey) {
            $request->session()->put(self::CONFIRMED, now()->getTimestamp());
        } elseif ($confirmed) {
            self::confirm($request, $user);
        }
        $user->forceFill(['last_login_on' => now()->format('Y-m-d')])->saveQuietly();
        if (! $withPasskey) {
            LocalLogin::log('login.succeeded', $user->organization_id, new Actor('user', $user->id));
        }
    }

    /** Adresse nach der Anmeldung; seit der letzten Prüfung neue Passkeys zeigt zuerst die Seite «Konto». */
    public static function destination(User $user): string
    {
        return $user->passkey_notice_at !== null ? url('/konto') : redirect()->intended('/stempeln')->getTargetUrl();
    }

    public static function confirm(Request $request, User $user): void
    {
        $request->session()->put(self::CONFIRMED, now()->getTimestamp());
        StepUp::confirmed($request, false, $user->id);
    }

    /** Die Bestätigung gilt nicht weiter, z. B. nach dem Entfernen des letzten Faktors. */
    public static function forget(Request $request): void
    {
        $request->session()->forget(self::CONFIRMED);
        StepUp::forget($request);
    }

    /** Neuer, noch unbestätigter Schlüssel; nur für Konten ohne zweiten Faktor. */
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
        $user->forceFill(['two_factor_confirmed_at' => now()])->save();
        LocalLogin::log('mfa.enabled', $user->organization_id, new Actor('user', $user->id));

        return self::renewRecoveryCodes($user);
    }

    /** @return list<string> neue Wiederherstellungscodes im Klartext (nur dieses eine Mal); bisherige gelten nicht mehr */
    public static function renewRecoveryCodes(User $user): array
    {
        ['plain' => $plain, 'hashes' => $hashes] = RecoveryCodes::generate();
        $user->forceFill(['two_factor_recovery_codes' => $hashes])->save();
        LocalLogin::log('mfa.recovery_renewed', $user->organization_id, new Actor('user', $user->id));

        return $plain;
    }

    public static function check(User $user, string $code): bool
    {
        if (! $user->hasTwoFactor()) {
            return false;
        }
        // hasTotp ist Bedingung: Bei einem Konto nur mit Passkey ist der Schlüssel leer, sein Code wäre berechenbar
        if ($user->hasTotp() && self::verifyTotp($user, $code)) {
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
        $secret = (string) $user->two_factor_secret;
        $step = $secret === '' ? null : Totp::verify($secret, $code, $user->two_factor_last_step);
        if ($step === null) {
            return false;
        }
        $user->forceFill(['two_factor_last_step' => $step])->save();

        return true;
    }
}
