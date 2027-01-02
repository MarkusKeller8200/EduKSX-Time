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
use Carbon\CarbonImmutable;
use EduKSX\Core\Accounts\FactorReset;
use EduKSX\Core\Accounts\PasskeyRequirement;
use EduKSX\Core\Auth\Passkeys;
use Illuminate\Support\Facades\DB;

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
            // wer die Ausnahme erteilt hat, gehört nicht zu den Daten der Person
            'email_unconfirmed_since' => $user->email_unconfirmed_since !== null ? Present::instant($user->email_unconfirmed_since) : null,
            'passkey_exception' => self::passkeyException($id),
            'passkey_lock' => self::instants(PasskeyRequirement::STATES, $id, ['deactivated_at', 'restored_at']),
            'passkey_link' => self::instants('account_passkey_links', $id, ['created_at', 'expires_at']),
            'account_factor_resets' => FactorReset::query()->where('account_id', $id)->orderBy('created_at')->get()->map(fn (FactorReset $reset): array => ['status' => $reset->status, 'created_at' => $reset->created_at !== null ? Present::instant($reset->created_at->toImmutable()) : null, 'reset_at' => $reset->reset_at !== null ? Present::instant($reset->reset_at->toImmutable()) : null])->all(),
            'device_sessions' => DeviceSession::query()->where('user_id', $id)->get()->map(Present::device(...))->all(),
        ];
    }

    /**
     * Zeitpunkte aus einer Tabelle des Core mit höchstens einer Zeile je Konto; null, wenn keiner gesetzt ist.
     *
     * @param  list<string>  $columns
     * @return array<string, string|null>|null
     */
    private static function instants(string $table, string $id, array $columns): ?array
    {
        $row = array_filter((array) DB::table($table)->where('account_id', $id)->first($columns), is_string(...));

        return $row !== [] ? [...array_fill_keys($columns, null), ...array_map(fn (string $at): string => Present::instant(CarbonImmutable::parse($at)), $row)] : null;
    }

    /** @return array{until: string, ended_at: string|null}|null */
    private static function passkeyException(string $id): ?array
    {
        $state = DB::table(PasskeyRequirement::STATES)->where('account_id', $id)->whereNotNull('exception_until')->first(['exception_until', 'exception_ended_at']);
        $instant = fn (mixed $at): ?string => is_string($at) ? Present::instant(CarbonImmutable::parse($at)) : null;

        return $state !== null ? ['until' => (string) $instant($state->exception_until), 'ended_at' => $instant($state->exception_ended_at)] : null;
    }
}
