<?php

namespace App\Time;

/** Ferienguthaben eines Jahres in Zehnteltagen. */
final readonly class VacationSummary
{
    public function __construct(
        public int $year,
        public ?int $entitlementTenths,
        public int $carriedOverTenths,
        public int $takenTenths,
        public int $plannedTenths,
    ) {}

    public function remainingTenths(): int
    {
        return ($this->entitlementTenths ?? 0) + $this->carriedOverTenths - $this->takenTenths - $this->plannedTenths;
    }

    /** @return array{year: int, entitlement_days: float|null, carried_over_days: float, taken_days: float, planned_days: float, remaining_days: float} */
    public function toArray(): array
    {
        return [
            'year' => $this->year,
            'entitlement_days' => $this->entitlementTenths !== null ? $this->entitlementTenths / 10 : null,
            'carried_over_days' => $this->carriedOverTenths / 10,
            'taken_days' => $this->takenTenths / 10,
            'planned_days' => $this->plannedTenths / 10,
            'remaining_days' => $this->remainingTenths() / 10,
        ];
    }
}
