<?php

namespace App\Enums;

/** Stand einer Abwesenheit. */
enum AbsenceStatus: string
{
    case Requested = 'requested';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Recorded = 'recorded';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Requested => 'beantragt',
            self::Approved => 'bewilligt',
            self::Rejected => 'abgelehnt',
            self::Recorded => 'erfasst',
            self::Cancelled => 'zurückgezogen',
        };
    }
}
