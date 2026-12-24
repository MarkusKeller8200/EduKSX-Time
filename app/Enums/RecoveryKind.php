<?php

namespace App\Enums;

/** Eingriff der Administration in den Zugang eines Kontos. */
enum RecoveryKind: string
{
    case Password = 'password';
    case SecondFactor = 'second_factor';
    case AdminRevoked = 'admin_revoked';
    case AdminGranted = 'admin_granted';

    public function label(): string
    {
        return match ($this) {
            self::Password => 'Passwort oder E-Mail',
            self::SecondFactor => 'Zweiter Faktor',
            self::AdminRevoked => 'Rolle «Administration» entzogen',
            self::AdminGranted => 'Rolle «Administration» erteilt',
        };
    }
}
