<?php

namespace App\Enums;

/** Bereich des Berufsauftrags (TIM-F-17). */
enum AnnualCategory: string
{
    case Teaching = 'teaching';
    case School = 'school';
    case Collaboration = 'collaboration';
    case Training = 'training';

    public function label(): string
    {
        return match ($this) {
            self::Teaching => 'Unterricht',
            self::School => 'Schule',
            self::Collaboration => 'Zusammenarbeit',
            self::Training => 'Weiterbildung',
        };
    }
}
