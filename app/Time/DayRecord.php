<?php

namespace App\Time;

use App\Models\Absence;
use App\Models\Booking;

/** Ein Arbeitstag einer Person: Buchungen, Berechnung, Soll und angerechnete Abwesenheit. */
final readonly class DayRecord
{
    /**
     * @param  list<Booking>  $bookings  aktive Buchungen nach Zeit
     * @param  list<Absence>  $absences  bewilligte und erfasste Abwesenheiten
     */
    public function __construct(
        public string $date,
        public array $bookings,
        public DayResult $result,
        public int $targetMinutes,
        public int $absenceMinutes,
        public int $vacationTenths,
        public array $absences,
        public ?string $calendarName,
        public bool $isToday,
    ) {}

    public function actualMinutes(): int
    {
        return $this->result->workMinutes();
    }

    public function balanceMinutes(): int
    {
        return $this->actualMinutes() + $this->absenceMinutes - $this->targetMinutes;
    }

    /** Vergangener Tag mit offener Buchung: «Gehen fehlt». */
    public function isIncomplete(): bool
    {
        return $this->result->isOpen && ! $this->isToday;
    }
}
