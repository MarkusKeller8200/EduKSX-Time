<?php

namespace App\Enums;

/** Halber Tag einer Abwesenheit. */
enum HalfDay: string
{
    case Morning = 'morning';
    case Afternoon = 'afternoon';

    public function label(): string
    {
        return match ($this) {
            self::Morning => 'Vormittag',
            self::Afternoon => 'Nachmittag',
        };
    }
}
