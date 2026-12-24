<?php

namespace App\Time;

use App\Enums\AbsenceStatus;
use App\Enums\AdjustmentKind;
use App\Enums\CalendarDayKind;
use App\Enums\EmploymentGroup;
use App\Enums\MonthStatus;
use App\Models\Absence;
use App\Models\BalanceAdjustment;
use App\Models\Booking;
use App\Models\CalendarDay;
use App\Models\MonthClosing;
use App\Models\User;
use App\Models\VacationEntitlement;
use App\Models\WorkingTimeRule;
use App\Models\WorkSchedule;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Zeitkonto einer Person: Tage, Monat, laufender Saldo und Ferien. Lädt je Zeitraum einmal und rechnet dann im
 * Speicher; der Saldo beginnt beim letzten eingereichten Monat bzw. beim Saldovortrag.
 */
final class TimeAccount
{
    /** @var Collection<int, WorkingTimeRule>|null */
    private ?Collection $rules = null;

    private readonly CarbonImmutable $now;

    public function __construct(private readonly User $user, ?CarbonImmutable $now = null)
    {
        $this->now = $now ?? CarbonImmutable::now();
    }

    public function today(): string
    {
        return LocalTime::dateOf($this->now);
    }

    public function rule(string $date): WorkingTimeRule
    {
        $this->rules ??= WorkingTimeRule::query()->orderByDesc('valid_from')->get();

        return $this->rules->first(fn (WorkingTimeRule $rule): bool => $rule->valid_from <= $date)
            ?? $this->rules->last()
            ?? abort(500, 'Es fehlt eine Arbeitszeitregel (php artisan time:einrichten).');
    }

    public function schedule(string $date): ?WorkSchedule
    {
        return $this->user->workSchedules->first(
            fn (WorkSchedule $schedule): bool => $schedule->valid_from <= $date && ($schedule->valid_until === null || $schedule->valid_until >= $date)
        );
    }

    public function day(string $date): DayRecord
    {
        return $this->days($date, $date)[0];
    }

    /** @return list<DayRecord> */
    public function days(string $from, string $until): array
    {
        if ($until < $from) {
            return [];
        }
        $bookings = Booking::query()->where('user_id', $this->user->id)->whereNull('cancelled_at')
            ->whereBetween('work_on', [$from, $until])->orderBy('booked_at')->orderBy('created_at')->orderBy('id')
            ->get()->groupBy('work_on');
        $calendar = CalendarDay::query()->where('starts_on', '<=', $until)->where('ends_on', '>=', $from)->orderBy('target_percent')->get();
        $absences = Absence::query()->with('absenceType')->where('user_id', $this->user->id)
            ->whereIn('status', [AbsenceStatus::Approved, AbsenceStatus::Recorded])
            ->where('valid_from', '<=', $until)->where('valid_until', '>=', $from)->orderBy('valid_from')->get();
        $today = $this->today();

        return array_map(function (string $date) use ($bookings, $calendar, $absences, $today): DayRecord {
            /** @var list<Booking> $dayBookings */
            $dayBookings = array_values(($bookings[$date] ?? collect())->all());
            $entries = $calendar->filter(fn (CalendarDay $day): bool => $day->starts_on <= $date && $day->ends_on >= $date);
            $dayAbsences = $absences->filter(fn (Absence $absence): bool => $absence->valid_from <= $date && $absence->valid_until >= $date);
            [$full, $percent, $calendarName] = $this->target($date, $entries);
            $target = (int) round($full * $percent / 100);
            $credit = 0;
            $vacation = 0;
            foreach ($dayAbsences as $absence) {
                $share = $absence->half_day !== null ? 0.5 : 1.0;
                $credit += $absence->absenceType->counts_as_target ? (int) round($target * $share) : 0;
                $vacation += $absence->absenceType->reduces_vacation && $target > 0 ? (int) round($percent / 10 * $share) : 0;
            }

            return new DayRecord(
                $date,
                $dayBookings,
                DayCalculator::calculate(self::points($dayBookings), $this->rule($date)->break_steps, $date === $today ? $this->now->getTimestamp() : null),
                $target,
                min($credit, $target),
                min($vacation, 10),
                array_values($dayAbsences->all()),
                $calendarName,
                $date === $today,
            );
        }, LocalTime::range($from, $until));
    }

    /**
     * @param  iterable<Booking>  $bookings
     * @return list<BookingPoint>
     */
    public static function points(iterable $bookings): array
    {
        $points = [];
        foreach ($bookings as $booking) {
            $points[] = new BookingPoint($booking->booking_kind, $booking->booked_at->getTimestamp());
        }

        return $points;
    }

    /** Saldo am Ende eines Tages, mit Vortrag und Ausgleich. */
    public function balanceAt(string $date): int
    {
        [$from, $carried] = $this->base($date);
        if ($from === null || $from > $date) {
            return $carried;
        }

        return $carried + self::sum($this->days($from, $date)) + $this->adjustments($from, $date);
    }

    /** Monatsübersicht (TIM-F-13); für eingereichte und visierte Monate mit den eingefrorenen Werten. */
    public function month(string $month): MonthSummary
    {
        $from = LocalTime::monthStart($month);
        $until = LocalTime::monthEnd($month);
        $closing = MonthClosing::query()->where('user_id', $this->user->id)->where('month_on', $from)->first();
        $days = $this->days($from, $until);
        $isFrozen = $closing !== null && $closing->status !== MonthStatus::Returned;
        // laufender Monat: Stand bis gestern, damit der heutige Tag den Saldo nicht vorübergehend senkt
        $asOf = min($until, LocalTime::addDays($this->today(), -1));
        $counted = array_filter($days, fn (DayRecord $day): bool => $day->date <= $asOf);
        // Tage vor dem Saldovortrag im selben Monat zählen nicht
        $opening = $this->opening($asOf);
        if ($opening !== null && $opening->effective_on > $from) {
            $counted = array_filter($counted, fn (DayRecord $day): bool => $day->date >= $opening->effective_on);
        }
        $vacation = $this->vacation((int) substr($from, 0, 4), $until);

        if ($isFrozen) {
            return new MonthSummary($from, $days, $closing, $until, $closing->target_minutes, $closing->actual_minutes, $closing->absence_minutes,
                $closing->adjustment_minutes, $closing->carried_minutes, $closing->total_minutes, $closing->vacation_taken_tenths, $vacation);
        }
        $total = $this->balanceAt($asOf);
        $target = array_sum(array_map(fn (DayRecord $day): int => $day->targetMinutes, $counted));
        $actual = array_sum(array_map(fn (DayRecord $day): int => $day->actualMinutes(), $counted));
        $absence = array_sum(array_map(fn (DayRecord $day): int => $day->absenceMinutes, $counted));
        $adjustments = $this->adjustments($opening !== null && $opening->effective_on > $from ? $opening->effective_on : $from, $asOf);

        return new MonthSummary($from, $days, $closing, $asOf, $target, $actual, $absence, $adjustments,
            $total - ($actual + $absence - $target) - $adjustments, $total,
            array_sum(array_map(fn (DayRecord $day): int => $day->vacationTenths, $days)), $vacation);
    }

    /** Ferien eines Kalenderjahrs in Zehnteltagen; «genommen» zählt bis zum Stichtag, «geplant» danach. */
    public function vacation(int $year, ?string $asOf = null): VacationSummary
    {
        $asOf ??= $this->today();
        $entitlement = VacationEntitlement::query()->where('user_id', $this->user->id)->where('entitlement_year', $year)->first();
        $taken = 0;
        $planned = 0;
        foreach ($this->vacationDays("{$year}-01-01", "{$year}-12-31") as $date => $tenths) {
            if ($date <= $asOf) {
                $taken += $tenths;
            } else {
                $planned += $tenths;
            }
        }

        return new VacationSummary($year, $entitlement?->entitlement_tenths, $entitlement->carried_over_tenths ?? 0, $taken, $planned);
    }

    /** @return array<string, int> Tag → Zehnteltage Ferien */
    private function vacationDays(string $from, string $until): array
    {
        $ranges = Absence::query()->where('user_id', $this->user->id)
            ->whereIn('status', [AbsenceStatus::Approved, AbsenceStatus::Recorded])
            ->whereHas('absenceType', fn ($query) => $query->where('reduces_vacation', true))
            ->where('valid_from', '<=', $until)->where('valid_until', '>=', $from)->get();
        $days = [];
        foreach ($ranges as $absence) {
            foreach ($this->days(max($from, $absence->valid_from), min($until, $absence->valid_until)) as $day) {
                if ($day->vacationTenths > 0) {
                    $days[$day->date] = $day->vacationTenths;
                }
            }
        }

        return $days;
    }

    /**
     * Soll des Tages ohne Kalender, Anteil nach Kalender und Name des Kalendereintrags.
     *
     * @param  Collection<int, CalendarDay>  $entries
     * @return array{0: int, 1: int, 2: string|null}
     */
    private function target(string $date, Collection $entries): array
    {
        $name = $entries->first()?->name;
        $schedule = $this->schedule($date);
        // Lehrpersonen haben kein Tagessoll, sondern eine Jahresarbeitszeit (TIM-F-17)
        if ($schedule === null || $schedule->employment_group === EmploymentGroup::Teacher || ! in_array(LocalTime::weekday($date), $schedule->workdays, true)) {
            return [0, 100, $name];
        }
        $percent = 100;
        foreach ($entries as $entry) {
            if ($entry->kind !== CalendarDayKind::SchoolHoliday || $schedule->is_off_in_school_holidays) {
                $percent = min($percent, $entry->target_percent);
            }
        }

        return [$schedule->daily_target_minutes ?? (int) round($this->rule($date)->daily_target_minutes * $schedule->workload_basis_points / 10000), $percent, $name];
    }

    /**
     * Beginn der Berechnung und Vortrag: letzter eingereichter Monat vor dem Datum, sonst der Saldovortrag bzw. das
     * erste Arbeitsmodell.
     *
     * @return array{0: string|null, 1: int}
     */
    private function base(string $date): array
    {
        $opening = $this->opening($date);
        $closing = MonthClosing::query()->where('user_id', $this->user->id)
            ->whereIn('status', [MonthStatus::Submitted, MonthStatus::Approved])
            ->where('month_on', '<', LocalTime::monthStart($date))
            ->orderByDesc('month_on')->first();
        if ($closing !== null && ($opening === null || $opening->effective_on <= LocalTime::monthEnd($closing->month_on))) {
            return [LocalTime::addDays(LocalTime::monthEnd($closing->month_on), 1), $closing->total_minutes];
        }

        return [$opening->effective_on ?? $this->user->workSchedules->last()?->valid_from, 0];
    }

    private function opening(string $date): ?BalanceAdjustment
    {
        return BalanceAdjustment::query()->where('user_id', $this->user->id)->where('adjustment_kind', AdjustmentKind::Opening)
            ->where('effective_on', '<=', $date)->orderByDesc('effective_on')->first();
    }

    private function adjustments(string $from, string $until): int
    {
        return (int) BalanceAdjustment::query()->where('user_id', $this->user->id)->whereBetween('effective_on', [$from, $until])->sum('minutes');
    }

    /** @param  iterable<DayRecord>  $days */
    private static function sum(iterable $days): int
    {
        $sum = 0;
        foreach ($days as $day) {
            $sum += $day->balanceMinutes();
        }

        return $sum;
    }
}
