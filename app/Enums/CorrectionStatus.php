<?php

namespace App\Enums;

/** Stand eines Korrekturantrags. */
enum CorrectionStatus: string
{
    case Requested = 'requested';
    case Confirmed = 'confirmed';
    case Rejected = 'rejected';
    case Withdrawn = 'withdrawn';

    public function label(): string
    {
        return match ($this) {
            self::Requested => 'beantragt',
            self::Confirmed => 'bestätigt',
            self::Rejected => 'abgelehnt',
            self::Withdrawn => 'zurückgezogen',
        };
    }
}
