<?php

namespace App\Enums;

/** Art eines Eintrags im Kalender. */
enum CalendarDayKind: string
{
    case PublicHoliday = 'public_holiday';
    case DayOff = 'day_off';
    case SchoolHoliday = 'school_holiday';

    public function label(): string
    {
        return match ($this) {
            self::PublicHoliday => 'Feiertag',
            self::DayOff => 'Freier Tag',
            self::SchoolHoliday => 'Schulferien',
        };
    }
}
