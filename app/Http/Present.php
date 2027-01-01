<?php

namespace App\Http;

use App\Auth\FactorResets;
use App\Enums\AnnualCategory;
use App\Enums\BookingKind;
use App\Enums\ClockState;
use App\Models\Absence;
use App\Models\AbsenceType;
use App\Models\AnnualPlan;
use App\Models\AnnualWorkEntry;
use App\Models\BalanceAdjustment;
use App\Models\Booking;
use App\Models\BookingCorrection;
use App\Models\BookingType;
use App\Models\CalendarDay;
use App\Models\DeviceSession;
use App\Models\MonthClosing;
use App\Models\PushSubscription;
use App\Models\SupervisorAssignment;
use App\Models\User;
use App\Models\VacationEntitlement;
use App\Models\WorkingTimeRule;
use App\Models\Workplace;
use App\Models\WorkSchedule;
use App\Time\BookingService;
use App\Time\DayCalculator;
use App\Time\DayRecord;
use App\Time\MonthSummary;
use App\Time\Segment;
use App\Time\TimeAccount;
use Carbon\CarbonImmutable;

/**
 * Ausgabe der API und der Seiten an einem Ort: nur benannte Felder, Zeitpunkte als ISO 8601 in UTC, Dauer in Minuten.
 */
final class Present
{
    public static function instant(?CarbonImmutable $at): ?string
    {
        return $at?->utc()->format('Y-m-d\TH:i:s\Z');
    }

    /** @return array<string, mixed> */
    public static function booking(Booking $booking): array
    {
        return [
            'id' => $booking->id,
            'booking_kind' => $booking->booking_kind->value,
            'booked_at' => self::instant($booking->booked_at),
            'work_on' => $booking->work_on,
            'booking_type_id' => $booking->booking_type_id,
            'origin' => $booking->origin->value,
            'is_offline' => $booking->is_offline,
            'is_clock_deviant' => $booking->is_clock_deviant,
            'cancelled_at' => self::instant($booking->cancelled_at),
        ];
    }

    /**
     * Stand der Stempeluhr. Enthält keinen Namen: Die App speichert die Antwort auf dem Gerät.
     *
     * @return array<string, mixed>
     */
    public static function status(User $user, bool $viaDevice, bool $isConnected): array
    {
        $now = CarbonImmutable::now();
        $account = new TimeAccount($user, $now);
        $last = (new BookingService)->last($user);
        $day = $account->day($account->today());
        $rule = $account->rule($day->date);
        $state = match (true) {
            $last === null, $last->booking_kind === BookingKind::ClockOut => ClockState::Out,
            $last->work_on !== $day->date => ClockState::Forgotten,
            $last->booking_kind === BookingKind::BreakStart => ClockState::OnBreak,
            default => ClockState::In,
        };
        $reached = $state === ClockState::Out || $state === ClockState::Forgotten ? null
            : DayCalculator::targetReachedAt(TimeAccount::points($day->bookings), $rule->break_steps, max(0, $day->targetMinutes - $day->absenceMinutes), $now->getTimestamp());

        return [
            // Pseudonym: ordnet die Warteschlange des Geräts dem Konto zu, ohne es zu nennen
            'account_key' => substr(hash_hmac('sha256', 'time-queue|'.$user->id, (string) config('app.key')), 0, 32),
            'via_device' => $viaDevice,
            'is_device_connected' => $isConnected,
            'is_push_available' => (bool) config('time.push.enabled'),
            'server_time' => self::instant($now),
            'state' => $state->value,
            'last_booking' => $last !== null ? self::booking($last) : null,
            'undo_until' => $last !== null && $last->origin->value !== 'backdated' && $last->received_at->addSeconds($rule->undo_seconds) > $now
                ? self::instant($last->received_at->addSeconds($rule->undo_seconds)) : null,
            'target_reached_at' => $reached !== null ? gmdate('Y-m-d\TH:i:s\Z', $reached) : null,
            // ohne Art der Abwesenheit: Die App legt den Stand auf dem Gerät ab
            'today' => [...self::day($day), 'absences' => []],
            'rule' => self::rule($rule),
            'booking_types' => array_values(BookingType::query()->where('is_active', true)->orderBy('sort_order')->get()->map(self::bookingType(...))->all()),
            // Orte der Schule für den Vergleich auf dem Gerät; dessen Position kommt nie zurück (TIM-NF-04)
            'workplaces' => array_values(Workplace::query()->where('is_active', true)->orderBy('name')->get()->map(self::workplace(...))->all()),
            'forgotten_since' => $state === ClockState::Forgotten ? $last->work_on : null,
        ];
    }

    /** @return array<string, mixed> */
    public static function day(DayRecord $day): array
    {
        return [
            'date' => $day->date,
            'is_today' => $day->isToday,
            'is_incomplete' => $day->isIncomplete(),
            'calendar_name' => $day->calendarName,
            'bookings' => array_map(self::booking(...), $day->bookings),
            'absences' => array_map(fn (Absence $absence): array => ['id' => $absence->id, 'name' => $absence->absenceType->name, 'half_day' => $absence->half_day?->value], $day->absences),
            'segments' => array_map(fn (Segment $segment): array => $segment->toArray(), $day->result->segments),
            'target_minutes' => $day->targetMinutes,
            'actual_minutes' => $day->actualMinutes(),
            'present_minutes' => $day->result->presentMinutes(),
            'stamped_break_minutes' => $day->result->stampedBreakMinutes(),
            'legal_break_minutes' => $day->result->legalBreakMinutes(),
            'absence_minutes' => $day->absenceMinutes,
            'balance_minutes' => $day->balanceMinutes(),
        ];
    }

    /** @return array<string, mixed> */
    public static function rule(WorkingTimeRule $rule): array
    {
        return [
            'id' => $rule->id,
            'valid_from' => $rule->valid_from,
            'daily_target_minutes' => $rule->daily_target_minutes,
            'break_steps' => array_map(fn (array $step): array => ['after_minutes' => $step['after_minutes'], 'break_minutes' => $step['break_minutes']], $rule->break_steps),
            'undo_seconds' => $rule->undo_seconds,
            'max_backdate_days' => $rule->max_backdate_days,
            'lock_version' => $rule->lock_version,
        ];
    }

    /** @return array<string, mixed> */
    public static function workplace(Workplace $workplace): array
    {
        return [
            'id' => $workplace->id, 'name' => $workplace->name, 'latitude' => $workplace->latitude_e6 / 1_000_000, 'longitude' => $workplace->longitude_e6 / 1_000_000,
            'radius_meters' => $workplace->radius_meters, 'is_active' => $workplace->is_active, 'lock_version' => $workplace->lock_version,
        ];
    }

    /** @return array<string, mixed> */
    public static function bookingType(BookingType $type): array
    {
        return ['id' => $type->id, 'type_key' => $type->type_key, 'name' => $type->name, 'symbol' => $type->symbol, 'sort_order' => $type->sort_order, 'is_active' => $type->is_active, 'lock_version' => $type->lock_version];
    }

    /** @return array<string, mixed> */
    public static function absenceType(AbsenceType $type): array
    {
        return [
            'id' => $type->id, 'type_key' => $type->type_key, 'name' => $type->name, 'counts_as_target' => $type->counts_as_target, 'reduces_vacation' => $type->reduces_vacation,
            'needs_approval' => $type->needs_approval, 'is_sensitive' => $type->is_sensitive, 'sort_order' => $type->sort_order, 'is_active' => $type->is_active, 'lock_version' => $type->lock_version,
        ];
    }

    /** @return array<string, mixed> */
    public static function calendarDay(CalendarDay $day): array
    {
        return ['id' => $day->id, 'starts_on' => $day->starts_on, 'ends_on' => $day->ends_on, 'name' => $day->name, 'kind' => $day->kind->value, 'target_percent' => $day->target_percent, 'lock_version' => $day->lock_version];
    }

    /** @return array<string, mixed> */
    public static function absence(Absence $absence): array
    {
        return [
            'id' => $absence->id,
            'absence_type_id' => $absence->absence_type_id,
            'absence_type_name' => $absence->absenceType->name,
            'valid_from' => $absence->valid_from,
            'valid_until' => $absence->valid_until,
            'half_day' => $absence->half_day?->value,
            'status' => $absence->status->value,
            'remark' => $absence->remark,
            'decided_at' => self::instant($absence->decided_at),
            'decision_note' => $absence->decision_note,
            'lock_version' => $absence->lock_version,
        ];
    }

    /** @return array<string, mixed> */
    public static function correction(BookingCorrection $correction): array
    {
        return [
            'id' => $correction->id,
            'work_on' => $correction->work_on,
            'proposed_bookings' => $correction->proposed_bookings,
            'reason' => $correction->reason,
            'status' => $correction->status->value,
            'decided_at' => self::instant($correction->decided_at),
            'decision_note' => $correction->decision_note,
            'lock_version' => $correction->lock_version,
        ];
    }

    /** @return array<string, mixed> */
    public static function closing(MonthClosing $closing): array
    {
        $totals = self::closingTotals($closing);
        unset($totals['credited_minutes']);

        return [...$totals, 'actual_minutes' => $closing->actual_minutes, 'absence_minutes' => $closing->absence_minutes, 'decided_at' => self::instant($closing->decided_at), 'decision_note' => $closing->decision_note];
    }

    /**
     * Summen für die Schulverwaltung, ohne die Begründung der vorgesetzten Person.
     *
     * @return array<string, mixed>
     */
    public static function closingTotals(MonthClosing $closing): array
    {
        return [
            'id' => $closing->id,
            'month' => substr($closing->month_on, 0, 7),
            'status' => $closing->status->value,
            'target_minutes' => $closing->target_minutes,
            // zusammen, damit niemand auf Krankheit schliesst
            'credited_minutes' => $closing->actual_minutes + $closing->absence_minutes,
            'adjustment_minutes' => $closing->adjustment_minutes,
            'carried_minutes' => $closing->carried_minutes,
            'total_minutes' => $closing->total_minutes,
            'vacation_taken_days' => $closing->vacation_taken_tenths / 10,
            'vacation_remaining_days' => $closing->vacation_remaining_tenths / 10,
            'submitted_at' => self::instant($closing->submitted_at),
            'lock_version' => $closing->lock_version,
        ];
    }

    /** @return array<string, mixed> */
    public static function month(MonthSummary $month): array
    {
        return [
            'month' => substr($month->monthOn, 0, 7),
            'as_of' => $month->asOf,
            'status' => $month->closing->status->value ?? 'open',
            'closing' => $month->closing !== null ? self::closing($month->closing) : null,
            'target_minutes' => $month->targetMinutes,
            'actual_minutes' => $month->actualMinutes,
            'absence_minutes' => $month->absenceMinutes,
            'balance_minutes' => $month->balanceMinutes(),
            'adjustment_minutes' => $month->adjustmentMinutes,
            'carried_minutes' => $month->carriedMinutes,
            'total_minutes' => $month->totalMinutes,
            'incomplete_days' => $month->incompleteDays(),
            'vacation' => $month->vacation->toArray(),
            'days' => array_map(self::day(...), $month->days),
        ];
    }

    /** @return array<string, mixed> */
    public static function schedule(WorkSchedule $schedule): array
    {
        return [
            'id' => $schedule->id,
            'user_id' => $schedule->user_id,
            'valid_from' => $schedule->valid_from,
            'valid_until' => $schedule->valid_until,
            'employment_group' => $schedule->employment_group->value,
            'workload_percent' => $schedule->workload_basis_points / 100,
            'job_title' => $schedule->job_title,
            'workdays' => $schedule->workdays,
            'daily_target_minutes' => $schedule->daily_target_minutes,
            'is_off_in_school_holidays' => $schedule->is_off_in_school_holidays,
            'source' => $schedule->source->value,
            'staffing_release_id' => $schedule->staffing_release_id,
            'lock_version' => $schedule->lock_version,
        ];
    }

    /** @return array<string, mixed> */
    public static function entitlement(VacationEntitlement $entitlement): array
    {
        return ['id' => $entitlement->id, 'user_id' => $entitlement->user_id, 'year' => $entitlement->entitlement_year, 'entitlement_days' => $entitlement->entitlement_tenths / 10, 'carried_over_days' => $entitlement->carried_over_tenths / 10, 'lock_version' => $entitlement->lock_version];
    }

    /** @return array<string, mixed> */
    public static function adjustment(BalanceAdjustment $adjustment): array
    {
        return ['id' => $adjustment->id, 'user_id' => $adjustment->user_id, 'effective_on' => $adjustment->effective_on, 'adjustment_kind' => $adjustment->adjustment_kind->value, 'minutes' => $adjustment->minutes, 'reason' => $adjustment->reason, 'lock_version' => $adjustment->lock_version];
    }

    /** @return array<string, mixed> */
    public static function supervisorAssignment(SupervisorAssignment $assignment): array
    {
        return ['id' => $assignment->id, 'user_id' => $assignment->user_id, 'supervisor_id' => $assignment->supervisor_id, 'supervisor_name' => $assignment->supervisor->name, 'valid_from' => $assignment->valid_from, 'valid_until' => $assignment->valid_until, 'lock_version' => $assignment->lock_version];
    }

    /** @return array<string, mixed> */
    public static function pushSubscription(PushSubscription $subscription): array
    {
        return [
            'service' => parse_url($subscription->endpoint, PHP_URL_HOST),
            'lunch_at' => sprintf('%02d:%02d', intdiv($subscription->lunch_minute, 60), $subscription->lunch_minute % 60),
            'lunch_minutes' => $subscription->lunch_length_minutes,
            'has_sound' => $subscription->has_sound,
            'last_start_on' => $subscription->start_sent_on,
        ];
    }

    /** @return array<string, mixed> */
    public static function device(DeviceSession $session): array
    {
        return ['id' => $session->id, 'label' => $session->label, 'last_used_on' => $session->last_used_on, 'expires_at' => self::instant($session->expires_at), 'created_at' => $session->created_at?->utc()->format('Y-m-d\TH:i:s\Z')];
    }

    /** @return array<string, mixed> */
    public static function user(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'previous_email' => $user->previous_email,
            'role' => $user->role->value,
            'has_two_factor' => $user->hasTwoFactor(),
            'has_passkey' => $user->hasPasskey(),
            'needs_factor_link' => FactorResets::mustUseLink($user),
            'is_active' => $user->isActive(),
            'lock_reason' => $user->lock_reason,
            'last_login_on' => $user->last_login_on !== null ? substr($user->last_login_on, 0, 10) : null,
            'lock_version' => $user->lock_version,
        ];
    }

    /** @return array<string, mixed> */
    public static function annualPlan(AnnualPlan $plan): array
    {
        return [
            'id' => $plan->id, 'user_id' => $plan->user_id, 'starts_on' => $plan->starts_on, 'ends_on' => $plan->ends_on, 'teaching_minutes' => $plan->teaching_minutes, 'school_minutes' => $plan->school_minutes,
            'collaboration_minutes' => $plan->collaboration_minutes, 'training_minutes' => $plan->training_minutes, 'carried_minutes' => $plan->carried_minutes, 'lock_version' => $plan->lock_version,
        ];
    }

    /** @return array<string, mixed> */
    public static function annualEntry(AnnualWorkEntry $entry): array
    {
        return ['id' => $entry->id, 'worked_on' => $entry->worked_on, 'category' => $entry->category->value, 'minutes' => $entry->minutes, 'remark' => $entry->remark, 'lock_version' => $entry->lock_version];
    }

    /**
     * @param  array{plan: AnnualPlan, reduction_days: int, categories: list<array{category: AnnualCategory, target_minutes: int, actual_minutes: int}>, target_minutes: int, actual_minutes: int, balance_minutes: int, carry_next_minutes: int}  $summary
     * @return array<string, mixed>
     */
    public static function annualSummary(array $summary): array
    {
        return [
            'plan' => self::annualPlan($summary['plan']),
            'reduction_days' => $summary['reduction_days'],
            'categories' => array_map(fn (array $row): array => ['category' => $row['category']->value, 'label' => $row['category']->label(), 'target_minutes' => $row['target_minutes'], 'actual_minutes' => $row['actual_minutes']], $summary['categories']),
            'target_minutes' => $summary['target_minutes'],
            'actual_minutes' => $summary['actual_minutes'],
            'balance_minutes' => $summary['balance_minutes'],
            'carry_next_minutes' => $summary['carry_next_minutes'],
        ];
    }
}
