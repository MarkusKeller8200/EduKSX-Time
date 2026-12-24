<?php

namespace App\Enums;

/** Art einer Saldobuchung. */
enum AdjustmentKind: string
{
    case Opening = 'opening';
    case Correction = 'correction';

    public function label(): string
    {
        return match ($this) {
            self::Opening => 'Saldovortrag',
            self::Correction => 'Ausgleich',
        };
    }
}
