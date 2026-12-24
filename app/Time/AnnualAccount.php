<?php

namespace App\Time;

use App\Enums\AbsenceStatus;
use App\Enums\AnnualCategory;
use App\Models\Absence;
use App\Models\AnnualPlan;
use App\Models\AnnualWorkEntry;

/**
 * Jahresarbeitszeit einer Lehrperson je Schuljahr (TIM-F-17): Soll je Bereich, gekürzt bei Absenzen über der Schwelle
 * (Vorgabe mehr als 30 Tage am Stück), geleistete Zeit und Übertrag ins nächste Schuljahr mit Grenzen.
 */
final class AnnualAccount
{
    /**
     * @return array{plan: AnnualPlan, reduction_days: int, categories: list<array{category: AnnualCategory, target_minutes: int, actual_minutes: int}>, target_minutes: int, actual_minutes: int, balance_minutes: int, carry_next_minutes: int}
     */
    public static function summary(AnnualPlan $plan): array
    {
        $days = LocalTime::daysBetween($plan->starts_on, $plan->ends_on) + 1;
        $reduction = self::reductionDays($plan);
        $factor = max(0, $days - $reduction) / $days;
        /** @var array<string, int|string> $actual */
        $actual = AnnualWorkEntry::query()->where('user_id', $plan->user_id)->whereBetween('worked_on', [$plan->starts_on, $plan->ends_on])
            ->groupBy('category')->selectRaw('category, sum(minutes) as total')->toBase()->pluck('total', 'category')->all();
        $categories = [];
        foreach ([
            [AnnualCategory::Teaching, $plan->teaching_minutes],
            [AnnualCategory::School, $plan->school_minutes],
            [AnnualCategory::Collaboration, $plan->collaboration_minutes],
            [AnnualCategory::Training, $plan->training_minutes],
        ] as [$category, $target]) {
            $categories[] = ['category' => $category, 'target_minutes' => (int) round($target * $factor), 'actual_minutes' => (int) ($actual[$category->value] ?? 0)];
        }
        $target = array_sum(array_column($categories, 'target_minutes'));
        $done = array_sum(array_column($categories, 'actual_minutes'));
        $balance = $plan->carried_minutes + $done - $target;

        return [
            'plan' => $plan,
            'reduction_days' => $reduction,
            'categories' => $categories,
            'target_minutes' => $target,
            'actual_minutes' => $done,
            'balance_minutes' => $balance,
            'carry_next_minutes' => max((int) config('time.annual.carry_min_minutes'), min((int) config('time.annual.carry_max_minutes'), $balance)),
        ];
    }

    /** Kalendertage zusammenhängender Absenzen (ohne Ferien), die länger als die Schwelle dauern. */
    private static function reductionDays(AnnualPlan $plan): int
    {
        $absences = Absence::query()->where('user_id', $plan->user_id)->whereIn('status', [AbsenceStatus::Approved, AbsenceStatus::Recorded])
            ->whereHas('absenceType', fn ($query) => $query->where('counts_as_target', true)->where('reduces_vacation', false))
            ->whereNull('half_day')->where('valid_from', '<=', $plan->ends_on)->where('valid_until', '>=', $plan->starts_on)
            ->orderBy('valid_from')->get();
        /** @var list<array{0: string, 1: string}> $spans */
        $spans = [];
        foreach ($absences as $absence) {
            $last = array_key_last($spans);
            if ($last !== null && $absence->valid_from <= LocalTime::addDays($spans[$last][1], 1)) {
                $spans[$last] = [$spans[$last][0], max($spans[$last][1], $absence->valid_until)];
            } else {
                $spans[] = [$absence->valid_from, $absence->valid_until];
            }
        }
        $days = 0;
        foreach ($spans as [$from, $until]) {
            // die Dauer zählt ganz, gekürzt wird nur der Teil in diesem Schuljahr
            if (LocalTime::daysBetween($from, $until) + 1 > (int) config('time.annual.absence_threshold_days')) {
                $days += LocalTime::daysBetween(max($from, $plan->starts_on), min($until, $plan->ends_on)) + 1;
            }
        }

        return $days;
    }
}
