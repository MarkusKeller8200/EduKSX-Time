<?php

namespace App\Time;

use App\Enums\BookingKind;

/** Buchung für die Berechnung: nur Art und Zeitpunkt (Unix-Sekunden). */
final readonly class BookingPoint
{
    public function __construct(public BookingKind $kind, public int $at) {}
}
