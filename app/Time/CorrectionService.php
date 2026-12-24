<?php

namespace App\Time;

use App\Enums\BookingKind;
use App\Enums\BookingOrigin;
use App\Enums\CorrectionStatus;
use App\Models\Booking;
use App\Models\BookingCorrection;
use App\Models\User;
use Carbon\CarbonImmutable;
use EduKSX\Core\Problem\ProblemException;
use Illuminate\Support\Facades\DB;

/**
 * Korrektur eines ganzen Tages per Antrag mit Begründung (TIM-F-12). Der Antrag enthält die richtige Liste der
 * Buchungen; so lässt sich auch ein vergessener Tag in einem Schritt nachtragen. Bestätigt die vorgesetzte Person,
 * werden abweichende Buchungen storniert und durch neue mit Verweis ersetzt, unveränderte bleiben.
 */
final class CorrectionService
{
    /** @param  list<array{booking_kind: string, booked_at: string, booking_type_id: string}>  $proposed */
    public function request(User $user, string $workOn, array $proposed, string $reason): BookingCorrection
    {
        return DB::transaction(function () use ($user, $workOn, $proposed, $reason): BookingCorrection {
            User::query()->whereKey($user->id)->lockForUpdate()->value('id');
            MonthLock::assertOpen($user->id, $workOn);
            $this->assertValid($workOn, $proposed);
            if (BookingCorrection::query()->where('user_id', $user->id)->where('work_on', $workOn)->where('status', CorrectionStatus::Requested)->exists()) {
                throw new ProblemException(409, 'correction_pending', 'Für diesen Tag ist schon ein Antrag offen. Bitte zuerst zurückziehen.');
            }

            return BookingCorrection::query()->create([
                'user_id' => $user->id,
                'work_on' => $workOn,
                'proposed_bookings' => $proposed,
                'reason' => $reason,
                'status' => CorrectionStatus::Requested,
            ]);
        });
    }

    public function withdraw(BookingCorrection $correction): void
    {
        $this->assertRequested($correction);
        $correction->update(['status' => CorrectionStatus::Withdrawn]);
    }

    public function decide(BookingCorrection $correction, User $supervisor, bool $approve, ?string $note): void
    {
        DB::transaction(function () use ($correction, $supervisor, $approve, $note): void {
            User::query()->whereKey($correction->user_id)->lockForUpdate()->value('id');
            $correction->refresh();
            $this->assertRequested($correction);
            if ($approve) {
                MonthLock::assertOpen($correction->user_id, $correction->work_on);
                $this->apply($correction);
            }
            $correction->update([
                'status' => $approve ? CorrectionStatus::Confirmed : CorrectionStatus::Rejected,
                'decided_by_id' => $supervisor->id,
                'decided_at' => CarbonImmutable::now(),
                'decision_note' => $note,
            ]);
        });
    }

    private function apply(BookingCorrection $correction): void
    {
        $this->assertValid($correction->work_on, $correction->proposed_bookings);
        $current = Booking::query()->where('user_id', $correction->user_id)->whereNull('cancelled_at')->where('work_on', $correction->work_on)->orderBy('booked_at')->get();
        $now = CarbonImmutable::now();
        $new = [];
        foreach ($correction->proposed_bookings as $proposal) {
            $at = CarbonImmutable::parse($proposal['booked_at'])->utc();
            // unverändert auf die Minute: ursprüngliche Buchung samt Sekunden behalten
            $key = $current->search(fn (Booking $booking): bool => $booking->booking_kind->value === $proposal['booking_kind']
                && $booking->booking_type_id === $proposal['booking_type_id'] && $booking->booked_at->startOfMinute()->equalTo($at->startOfMinute()));
            if ($key !== false) {
                $current->forget($key);
            } else {
                $new[] = [$proposal, $at];
            }
        }
        foreach ($current as $booking) {
            $booking->update(['cancelled_at' => $now, 'cancel_reason' => 'corrected', 'booking_correction_id' => $correction->id]);
        }
        foreach ($new as [$proposal, $at]) {
            $key = $current->search(fn (Booking $booking): bool => $booking->booking_kind->value === $proposal['booking_kind']);
            $replaced = $key !== false ? $current->pull($key) : null;
            Booking::query()->create([
                'user_id' => $correction->user_id,
                'booking_type_id' => $proposal['booking_type_id'],
                'replaces_id' => $replaced?->id,
                'booking_correction_id' => $correction->id,
                'booking_kind' => $proposal['booking_kind'],
                'booked_at' => $at,
                'work_on' => $correction->work_on,
                'origin' => BookingOrigin::Correction,
                'received_at' => $now,
            ]);
        }
    }

    /** @param  list<array{booking_kind: string, booked_at: string, booking_type_id: string}>  $proposed */
    private function assertValid(string $workOn, array $proposed): void
    {
        $points = array_map(fn (array $entry): BookingPoint => new BookingPoint(BookingKind::from($entry['booking_kind']), CarbonImmutable::parse($entry['booked_at'])->getTimestamp()), $proposed);
        $first = $points[0] ?? null;
        $last = $points[count($points) - 1] ?? null;
        if ($first === null || $last === null) {
            return;   // leere Liste: alle Buchungen des Tages waren falsch
        }
        $isClosed = $last->kind === BookingKind::ClockOut || $workOn === LocalTime::today();
        if (! DayCalculator::isValidSequence($points) || ! $isClosed) {
            throw new ProblemException(422, 'invalid_sequence', 'Die Buchungen müssen mit «Kommen» beginnen, mit «Gehen» enden und zeitlich geordnet sein.');
        }
        if (LocalTime::dateOf(CarbonImmutable::createFromTimestampUTC($first->at)) !== $workOn
            || $last->at - $first->at > (int) config('time.bookings.max_shift_hours') * 3600
            || $last->at > CarbonImmutable::now()->getTimestamp()) {
            throw new ProblemException(422, 'invalid_time', 'Die Buchungen müssen am gewählten Tag beginnen, höchstens '.config('time.bookings.max_shift_hours').' Stunden dauern und dürfen nicht in der Zukunft liegen.');
        }
    }

    private function assertRequested(BookingCorrection $correction): void
    {
        if ($correction->status !== CorrectionStatus::Requested) {
            throw new ProblemException(409, 'already_decided', 'Dieser Antrag ist nicht mehr offen.');
        }
    }
}
