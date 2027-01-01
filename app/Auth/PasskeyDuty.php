<?php

namespace App\Auth;

use App\Models\User;
use Carbon\CarbonImmutable;
use EduKSX\Core\Accounts\PasskeyRequirement;
use EduKSX\Core\Accounts\PasskeyStep;
use EduKSX\Core\Auth\Passkeys;

/**
 * Passkey-Pflicht (KONZEPT-ANMELDUNG §3d) mit eduksx/core: Fristen, Ausnahmen und Sperre rechnet der Core, hier stehen nur die
 * Fragen des Moduls. Notfallkonten sind ausgenommen (PP9); für sie hängt die Anmeldung an keiner dieser Abfragen (NK4).
 */
final class PasskeyDuty
{
    /** Ist die Pflicht für die Schule eingeschaltet? */
    public static function isOn(): bool
    {
        return PasskeyRequirement::enabledAt() !== null;
    }

    /** Gilt die Pflicht jetzt für dieses Konto, auch schon während der Frist? Nicht während einer Ausnahme. */
    public static function applies(User $user): bool
    {
        return ! $user->isEmergency() && self::requirement()->applies($user->id);
    }

    /** Fällt das Konto unter die Pflicht, auch mit einer Ausnahme? Dann meldet ein Wiederherstellungscode nie an (PP3). */
    public static function covers(User $user): bool
    {
        return self::dueAt($user) !== null;
    }

    public static function dueAt(User $user): ?CarbonImmutable
    {
        return $user->isEmergency() ? null : self::requirement()->dueAt($user->id);
    }

    /** Wie geht es nach dem richtigen Passwort weiter? `$withCode`: mit dem Code der Authenticator-App, nie einem Wiederherstellungscode. */
    public static function step(User $user, bool $withCode): PasskeyStep
    {
        return $user->isEmergency() ? PasskeyStep::Open : self::requirement()->afterPassword($user->id, $withCode);
    }

    /** Frist abgelaufen und noch kein Passkey: Alles ausser dem Einrichten ist zu (PP10), auch das Stempeln auf verbundenen Geräten. */
    public static function isOverdue(User $user): bool
    {
        return self::step($user, true) === PasskeyStep::Setup;
    }

    /** Fehlt unter der Pflicht noch ein brauchbarer Passkey? Einer von vorher zählt wie im Core erst nach der ersten Anmeldung damit. */
    public static function lacksPasskey(User $user): bool
    {
        return self::applies($user) && Passkeys::countUsable($user->id, PasskeyRequirement::enabledAt()) === 0;
    }

    /** Bis wann die Person ihren ersten Passkey einrichtet; null, wenn sie nichts tun muss. */
    public static function promptUntil(User $user): ?CarbonImmutable
    {
        return self::lacksPasskey($user) ? self::dueAt($user) : null;
    }

    /** Belegt der Code der Authenticator-App die erste Einrichtung? Nur einer, der schon vor der Pflicht bestand (PP10). */
    public static function codeProves(User $user): bool
    {
        $since = PasskeyRequirement::enabledAt();

        return $user->hasTotp() && $since !== null && $user->two_factor_confirmed_at?->lessThanOrEqualTo($since) === true;
    }

    /** Neuer Faktor über den Weg des Moduls, z. B. nach ausgeschalteter Pflicht: Die Sperre des Core für das Konto ist damit erledigt. */
    public static function restored(User $user): void
    {
        if (PasskeyRequirement::state($user->id)?->deactivated_at !== null) {
            PasskeyRequirement::restored($user->id, $user->organization_id, passkey: false);
        }
    }

    private static function requirement(): PasskeyRequirement
    {
        return app(PasskeyRequirement::class);
    }
}
