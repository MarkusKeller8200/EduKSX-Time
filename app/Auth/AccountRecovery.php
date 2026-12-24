<?php

namespace App\Auth;

use App\Models\User;
use EduKSX\Core\Auth\Passkeys;
use EduKSX\Core\Problem\ProblemException;
use Illuminate\Support\Facades\DB;

/**
 * Hilfe bei verlorenem Zugang (KONZEPT-ANMELDUNG §3c). Wer den zweiten Faktor zurücksetzt oder den Link dazu ausgibt, darf
 * innert 24 Stunden nicht auch das Passwort oder die E-Mail desselben Kontos ändern und umgekehrt: Sonst könnte eine
 * einzelne Person ein Konto übernehmen (ZF6).
 */
final class AccountRecovery
{
    public const PASSWORD = 'password';

    public const SECOND_FACTOR = 'second_factor';

    private const LOCK_HOURS = 24;

    /** Bricht ab, wenn dieselbe Person vor Kurzem den anderen Teil des Zugangs zurückgesetzt hat. */
    public static function assertAllowed(User $user, User $by, string $kind): void
    {
        if ($user->recovery_kind === null || $user->recovery_kind === $kind || $user->recovery_by_id !== $by->id || $user->recovery_at === null || $user->recovery_at->lte(now()->subHours(self::LOCK_HOURS))) {
            return;
        }

        throw new ProblemException(409, 'second_person_required', 'Sie haben für dieses Konto in den letzten 24 Stunden schon '.($kind === self::PASSWORD ? 'den zweiten Faktor' : 'das Passwort').' zurückgesetzt. Bitte eine andere Person der Administration fragen oder morgen nochmals versuchen.');
    }

    public static function record(User $user, ?User $by, string $kind): void
    {
        $user->update(['recovery_kind' => $kind, 'recovery_at' => now(), 'recovery_by_id' => $by?->id]);
    }

    /** TOTP, Passkeys und Wiederherstellungscodes zusammen entfernen (ZF5) und alle Sitzungen beenden (ZF3). */
    public static function resetSecondFactor(User $user, ?User $by): void
    {
        DB::transaction(function () use ($user, $by): void {
            $user->update(['two_factor_secret' => null, 'two_factor_confirmed_at' => null, 'two_factor_recovery_codes' => null, 'two_factor_last_step' => null, 'passkey_notice_at' => null]);
            Passkeys::forgetAccount($user->id);
            self::record($user, $by, self::SECOND_FACTOR);
            Sessions::endEverywhere($user, $by);
        });
    }
}
