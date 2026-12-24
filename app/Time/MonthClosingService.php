<?php

namespace App\Time;

use App\Enums\AbsenceStatus;
use App\Enums\CorrectionStatus;
use App\Enums\MonthStatus;
use App\Models\Absence;
use App\Models\BalanceAdjustment;
use App\Models\BookingCorrection;
use App\Models\MonthClosing;
use App\Models\User;
use App\Support\Outbox;
use Carbon\CarbonImmutable;
use EduKSX\Core\Problem\ProblemException;
use Illuminate\Support\Facades\DB;

/**
 * Monat einreichen, visieren und zurückgeben (TIM-F-14). Ab dem Einreichen sind die Werte eingefroren und der Monat
 * gesperrt. Die Monate folgen lückenlos aufeinander, damit der Vortrag stimmt.
 */
final class MonthClosingService
{
    public function submit(User $user, string $month): MonthClosing
    {
        return DB::transaction(function () use ($user, $month): MonthClosing {
            User::query()->whereKey($user->id)->lockForUpdate()->value('id');
            $account = new TimeAccount($user);
            $monthOn = LocalTime::monthStart($month);
            $monthEnd = LocalTime::monthEnd($month);
            if ($monthEnd >= $account->today()) {
                throw new ProblemException(409, 'month_not_over', 'Der Monat lässt sich erst nach seinem Ende einreichen.');
            }
            $summary = $account->month($monthOn);
            if ($summary->closing !== null && $summary->closing->status !== MonthStatus::Returned) {
                throw new ProblemException(409, 'month_locked', 'Der Monat ist schon eingereicht.');
            }
            if ($summary->incompleteDays() !== []) {
                throw new ProblemException(409, 'month_incomplete', 'Es fehlt «Gehen» am '.implode(', ', array_map(self::format(...), $summary->incompleteDays())).'.');
            }
            $this->assertNothingPending($user, $monthOn, $monthEnd);
            $this->assertPreviousClosed($user, $monthOn);

            $closing = $summary->closing ?? new MonthClosing(['user_id' => $user->id, 'month_on' => $monthOn]);
            $closing->fill([
                'status' => MonthStatus::Submitted,
                'target_minutes' => $summary->targetMinutes,
                'actual_minutes' => $summary->actualMinutes,
                'absence_minutes' => $summary->absenceMinutes,
                'adjustment_minutes' => $summary->adjustmentMinutes,
                'carried_minutes' => $summary->carriedMinutes,
                'total_minutes' => $summary->totalMinutes,
                'vacation_taken_tenths' => $summary->vacationTakenTenths,
                'vacation_remaining_tenths' => $summary->vacation->remainingTenths(),
                'submitted_at' => CarbonImmutable::now(),
                'decided_by_id' => null,
                'decided_at' => null,
                'decision_note' => null,
            ])->save();
            $this->announce($closing);

            return $closing;
        });
    }

    public function approve(MonthClosing $closing, User $supervisor): void
    {
        if ($closing->status !== MonthStatus::Submitted) {
            throw new ProblemException(409, 'already_decided', 'Dieser Monat wartet nicht auf ein Visum.');
        }
        $this->decide($closing, $supervisor, MonthStatus::Approved, null);
    }

    /** Zurückgeben mit Begründung; der Monat ist wieder offen. Nur, solange kein späterer Monat darauf aufbaut. */
    public function return(MonthClosing $closing, User $supervisor, string $note): void
    {
        if ($closing->status === MonthStatus::Returned) {
            throw new ProblemException(409, 'already_decided', 'Dieser Monat ist schon zurückgegeben.');
        }
        if (MonthClosing::query()->where('user_id', $closing->user_id)->where('month_on', '>', $closing->month_on)->whereIn('status', [MonthStatus::Submitted, MonthStatus::Approved])->exists()) {
            throw new ProblemException(409, 'later_month_closed', 'Ein späterer Monat ist schon eingereicht. Bitte zuerst diesen zurückgeben.');
        }
        $this->decide($closing, $supervisor, MonthStatus::Returned, $note);
    }

    private function decide(MonthClosing $closing, User $supervisor, MonthStatus $status, ?string $note): void
    {
        DB::transaction(function () use ($closing, $supervisor, $status, $note): void {
            $closing->update(['status' => $status, 'decided_by_id' => $supervisor->id, 'decided_at' => CarbonImmutable::now(), 'decision_note' => $note]);
            $this->announce($closing);
        });
    }

    private function assertNothingPending(User $user, string $from, string $until): void
    {
        $pending = BookingCorrection::query()->where('user_id', $user->id)->where('status', CorrectionStatus::Requested)->whereBetween('work_on', [$from, $until])->exists()
            || Absence::query()->where('user_id', $user->id)->where('status', AbsenceStatus::Requested)->where('valid_from', '<=', $until)->where('valid_until', '>=', $from)->exists();
        if ($pending) {
            throw new ProblemException(409, 'requests_pending', 'In diesem Monat sind noch Anträge offen.');
        }
    }

    private function assertPreviousClosed(User $user, string $monthOn): void
    {
        $previous = LocalTime::monthStart(LocalTime::addDays($monthOn, -1));
        $start = $user->workSchedules()->min('valid_from');
        $hasEarlier = MonthClosing::query()->where('user_id', $user->id)->where('month_on', '<', $monthOn)->exists();
        // der erste Monat darf der Monat des Eintritts oder ein späterer Einstieg (Saldovortrag) sein
        if ($start === null || $start > LocalTime::monthEnd($previous) || (! $hasEarlier && $this->startsWithOpening($user, $monthOn))) {
            return;
        }
        if (! MonthLock::isLocked($user->id, $previous)) {
            throw new ProblemException(409, 'previous_month_open', 'Bitte zuerst den Vormonat einreichen.');
        }
    }

    private function startsWithOpening(User $user, string $monthOn): bool
    {
        return BalanceAdjustment::query()->where('user_id', $user->id)->where('adjustment_kind', 'opening')
            ->whereBetween('effective_on', [$monthOn, LocalTime::monthEnd($monthOn)])->exists();
    }

    /** Ereignis für andere Module: nur Kennungen und Stand (KONZEPT-TIME §6). */
    private function announce(MonthClosing $closing): void
    {
        Outbox::add('time.month_closing.changed', ['month_closing_id' => $closing->id, 'month' => substr($closing->month_on, 0, 7), 'status' => $closing->status->value]);
    }

    private static function format(string $date): string
    {
        return ltrim(substr($date, 8, 2), '0').'.'.ltrim(substr($date, 5, 2), '0').'.';
    }
}
