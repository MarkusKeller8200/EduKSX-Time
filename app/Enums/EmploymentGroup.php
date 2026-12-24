<?php

namespace App\Enums;

/** Personalgruppe (TI3): Tagessoll oder Jahresarbeitszeit nach Berufsauftrag. */
enum EmploymentGroup: string
{
    case Staff = 'staff';
    case Teacher = 'teacher';

    public function label(): string
    {
        return match ($this) {
            self::Staff => 'Verwaltung, Betreuung, Assistenz',
            self::Teacher => 'Lehrperson (Jahresarbeitszeit)',
        };
    }
}
