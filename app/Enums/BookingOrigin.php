<?php

namespace App\Enums;

/** Herkunft einer Buchung. */
enum BookingOrigin: string
{
    case App = 'app';
    case Web = 'web';
    case Backdated = 'backdated';
    case Correction = 'correction';

    public function label(): string
    {
        return match ($this) {
            self::App => 'App',
            self::Web => 'Browser',
            self::Backdated => 'nachgetragen',
            self::Correction => 'Korrektur',
        };
    }
}
