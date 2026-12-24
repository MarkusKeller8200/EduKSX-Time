<?php

namespace App\Time;

use App\Models\MonthClosing;

/** Monatsübersicht: Summen in Minuten, Ferien in Zehnteltagen. */
final readonly class MonthSummary
{
    /** @param  list<DayRecord>  $days */
    public function __construct(
        public string $monthOn,
        public array $days,
        public ?MonthClosing $closing,
        public string $asOf,
        public int $targetMinutes,
        public int $actualMinutes,
        public int $absenceMinutes,
        public int $adjustmentMinutes,
        public int $carriedMinutes,
        public int $totalMinutes,
        public int $vacationTakenTenths,
        public VacationSummary $vacation,
    ) {}

    public function balanceMinutes(): int
    {
        return $this->actualMinutes + $this->absenceMinutes - $this->targetMinutes;
    }

    /** @return list<string> vergangene Tage, an denen «Gehen» fehlt */
    public function incompleteDays(): array
    {
        return array_values(array_map(fn (DayRecord $day): string => $day->date, array_filter($this->days, fn (DayRecord $day): bool => $day->isIncomplete())));
    }
}
