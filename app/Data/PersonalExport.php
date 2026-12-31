<?php

namespace App\Data;

use App\Http\Present;
use App\Models\Absence;
use App\Models\AccountRecovery;
use App\Models\AdminRequest;
use App\Models\AnnualPlan;
use App\Models\AnnualWorkEntry;
use App\Models\BalanceAdjustment;
use App\Models\Booking;
use App\Models\BookingCorrection;
use App\Models\DeviceSession;
use App\Models\MonthClosing;
use App\Models\PushSubscription;
use App\Models\SupervisorAssignment;
use App\Models\User;
use App\Models\VacationEntitlement;
use App\Models\WorkSchedule;
use EduKSX\Core\Accounts\FactorReset;
use EduKSX\Core\Auth\Passkeys;

/** Alle Angaben zu einer Person in einem Format für die Auskunft (DB-Standard B8). */
final class PersonalExport
{
    /** @return array<string, mixed> */
    public static function for(User $user): array
    {
        $id = $user->id;

        return [
            'exported_at' => Present::instant(now()->toImmutable()),
            'module' => 'time',
            'account' => Present::user($user),
            'work_schedules' => WorkSchedule::query()->where('user_id', $id)->orderBy('valid_from')->get()->map(Present::schedule(...))->all(),
            'supervisors' => SupervisorAssignment::query()->with('supervisor')->where('user_id', $id)->orderBy('valid_from')->get()->map(Present::supervisorAssignment(...))->all(),
            'bookings' => Booking::query()->where('user_id', $id)->orderBy('booked_at')->get()->map(fn (Booking $booking): array => [
                ...Present::booking($booking),
                'received_at' => Present::instant($booking->received_at),
                'clock_offset_seconds' => $booking->clock_offset_seconds,
                'cancel_reason' => $booking->cancel_reason,
            ])->all(),
            'booking_corrections' => BookingCorrection::query()->where('user_id', $id)->orderBy('work_on')->get()->map(Present::correction(...))->all(),
            'absences' => Absence::query()->with('absenceType')->where('user_id', $id)->orderBy('valid_from')->get()->map(Present::absence(...))->all(),
            'vacation_entitlements' => VacationEntitlement::query()->where('user_id', $id)->orderBy('entitlement_year')->get()->map(Present::entitlement(...))->all(),
            'balance_adjustments' => BalanceAdjustment::query()->where('user_id', $id)->orderBy('effective_on')->get()->map(Present::adjustment(...))->all(),
            'month_closings' => MonthClosing::query()->where('user_id', $id)->orderBy('month_on')->get()->map(Present::closing(...))->all(),
            'annual_plans' => AnnualPlan::query()->where('user_id', $id)->orderBy('starts_on')->get()->map(Present::annualPlan(...))->all(),
            'annual_work_entries' => AnnualWorkEntry::query()->where('user_id', $id)->orderBy('worked_on')->get()->map(Present::annualEntry(...))->all(),
            'push_subscriptions' => PushSubscription::query()->where('user_id', $id)->get()->map(Present::pushSubscription(...))->all(),
            'passkeys' => Passkeys::forOwner($id),
            'account_recoveries' => AccountRecovery::query()->where('user_id', $id)->orderBy('recovered_at')->get()->map(fn (AccountRecovery $recovery): array => ['recovery_kind' => $recovery->recovery_kind->value, 'recovered_at' => Present::instant($recovery->recovered_at)])->all(),
            'admin_requests' => AdminRequest::query()->where(fn ($query) => $query->where('user_id', $id)->orWhere('requested_by_id', $id))->orderBy('expires_at')->get()->map(fn (AdminRequest $request): array => ['is_requested_by_me' => $request->requested_by_id === $id, 'expires_at' => Present::instant($request->expires_at)])->all(),
            'account_factor_resets' => FactorReset::query()->where('account_id', $id)->orderBy('created_at')->get()->map(fn (FactorReset $reset): array => ['status' => $reset->status, 'created_at' => $reset->created_at !== null ? Present::instant($reset->created_at->toImmutable()) : null, 'reset_at' => $reset->reset_at !== null ? Present::instant($reset->reset_at->toImmutable()) : null])->all(),
            'device_sessions' => DeviceSession::query()->where('user_id', $id)->get()->map(Present::device(...))->all(),
        ];
    }
}
