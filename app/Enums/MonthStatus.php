<?php

namespace App\Enums;

/** Stand eines Monatsabschlusses. */
enum MonthStatus: string
{
    case Submitted = 'submitted';
    case Approved = 'approved';
    case Returned = 'returned';

    public function label(): string
    {
        return match ($this) {
            self::Submitted => 'eingereicht',
            self::Approved => 'visiert',
            self::Returned => 'zurückgegeben',
        };
    }
}
