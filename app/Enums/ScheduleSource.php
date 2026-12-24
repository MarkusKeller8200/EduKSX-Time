<?php

namespace App\Enums;

/** Herkunft eines Arbeitsmodells. */
enum ScheduleSource: string
{
    case Manual = 'manual';
    case Staffing = 'staffing';

    public function label(): string
    {
        return match ($this) {
            self::Manual => 'von Hand',
            self::Staffing => 'aus der Pensenplanung',
        };
    }
}
