<?php

namespace App\Time;

/** Ergebnis der Tagesberechnung in Sekunden. */
final readonly class DayResult
{
    /** @param  list<Segment>  $segments */
    public function __construct(
        public array $segments,
        public int $workSeconds,
        public int $stampedBreakSeconds,
        public int $legalBreakSeconds,
        public bool $isOpen,
    ) {}

    /** Ist in ganzen Minuten (kaufmännisch gerundet, je Tag einmal). */
    public function workMinutes(): int
    {
        return (int) round($this->workSeconds / 60);
    }

    public function presentMinutes(): int
    {
        return (int) round(($this->workSeconds + $this->legalBreakSeconds) / 60);
    }

    public function stampedBreakMinutes(): int
    {
        return (int) round($this->stampedBreakSeconds / 60);
    }

    public function legalBreakMinutes(): int
    {
        return (int) round($this->legalBreakSeconds / 60);
    }
}
