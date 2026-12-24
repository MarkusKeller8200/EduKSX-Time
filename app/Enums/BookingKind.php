<?php

namespace App\Enums;

/** Art einer Buchung. */
enum BookingKind: string
{
    case ClockIn = 'clock_in';
    case BreakStart = 'break_start';
    case BreakEnd = 'break_end';
    case ClockOut = 'clock_out';

    public function label(): string
    {
        return match ($this) {
            self::ClockIn => 'Kommen',
            self::BreakStart => 'Pause',
            self::BreakEnd => 'Pause beendet',
            self::ClockOut => 'Gehen',
        };
    }
}
