<?php

namespace App\Time;

use App\Enums\BookingKind;
use App\Enums\BookingOrigin;
use App\Models\Booking;
use App\Models\BookingType;
use App\Models\DeviceSession;
use App\Models\User;
use Carbon\CarbonImmutable;
use EduKSX\Core\Problem\ProblemException;
use Illuminate\Support\Facades\DB;

/**
 * Buchen, rückgängig machen und Gehen nachtragen (TIM-F-01, 05 bis 07). Gleiche ID heisst gleiche Buchung
 * (TIM-NF-01); alles läuft je Person nacheinander, damit zwei Geräte keine widersprüchlichen Buchungen anlegen.
 */
final class BookingService
{
    /**
     * @param  int  $clockOffset  Serverzeit minus Gerätezeit in Sekunden (TIM-NF-03)
     * @return array{booking: Booking, created: bool}
     */
    public function record(
        User $user,
        string $id,
        BookingKind $kind,
        CarbonImmutable $bookedAt,
        ?string $bookingTypeId,
        BookingOrigin $origin,
        ?DeviceSession $device = null,
        bool $isOffline = false,
        int $clockOffset = 0,
        ?CarbonImmutable $undoneAt = null,
    ): array {
        return $this->serialized($user, function () use ($user, $id, $kind, $bookedAt, $bookingTypeId, $origin, $device, $isOffline, $clockOffset, $undoneAt): array {
            $existing = Booking::query()->withoutGlobalScope('organization')->find($id);
            if ($existing !== null) {
                if ($existing->user_id !== $user->id || $existing->booking_kind !== $kind) {
                    throw new ProblemException(409, 'booking_id_conflict', 'Die Kennung der Buchung ist schon vergeben.');
                }

                return ['booking' => $existing, 'created' => false];
            }
            $now = CarbonImmutable::now();
            $tolerance = (int) config('time.bookings.clock_tolerance_seconds');
            if ($bookedAt > $now->addSeconds($tolerance)) {
                throw new ProblemException(422, 'booking_in_future', 'Die Buchung liegt in der Zukunft. Bitte die Uhr des Geräts prüfen.');
            }
            $bookedAt = $bookedAt->min($now);
            if ($bookedAt < $now->subDays((int) config('time.bookings.max_offline_days'))) {
                throw new ProblemException(422, 'booking_too_old', 'Die Buchung ist zu alt. Bitte für diesen Tag eine Korrektur beantragen.');
            }
            $points = $this->dayFor($user, $kind, $bookedAt);
            MonthLock::assertOpen($user->id, $points['work_on']);
            if ($undoneAt === null) {
                $this->assertSequence($points['bookings'], $kind, $bookedAt);
            }

            $booking = new Booking([
                'user_id' => $user->id,
                'booking_type_id' => $points['booking_type_id'] ?? $this->bookingType($bookingTypeId),
                'device_session_id' => $device?->id,
                'booking_kind' => $kind,
                'booked_at' => $bookedAt,
                'work_on' => $points['work_on'],
                'origin' => $origin,
                // auch dann, wenn ein Gerät eine alte Zeit als frische Buchung schickt
                'is_offline' => $isOffline || $bookedAt < $now->subSeconds($tolerance),
                'clock_offset_seconds' => $clockOffset,
                'is_clock_deviant' => abs($clockOffset) > $tolerance,
                'received_at' => $now,
                'cancelled_at' => $undoneAt?->min($now),
                'cancel_reason' => $undoneAt !== null ? ($now->diffInSeconds($bookedAt, true) > $tolerance ? 'undone_offline' : 'undone') : null,
            ]);
            $booking->id = $id;
            $booking->save();

            return ['booking' => $booking, 'created' => true];
        });
    }

    /**
     * Letzte Buchung zurücknehmen (TIM-F-05): Storno, die Zeile bleibt. $cancelledAt ist der Zeitpunkt auf dem Gerät,
     * wenn das Rückgängigmachen offline geschah.
     */
    public function undo(User $user, string $id, ?CarbonImmutable $cancelledAt = null): Booking
    {
        return $this->serialized($user, function () use ($user, $id, $cancelledAt): Booking {
            $booking = Booking::query()->where('user_id', $user->id)->findOrFail($id);
            if ($booking->cancelled_at !== null) {
                return $booking;
            }
            $now = CarbonImmutable::now();
            $last = $this->last($user);
            $seconds = (new TimeAccount($user))->rule($booking->work_on)->undo_seconds;
            $elapsed = $cancelledAt !== null ? $booking->booked_at->diffInSeconds($cancelledAt) : $booking->received_at->diffInSeconds($now);
            if ($last?->id !== $booking->id || $booking->origin === BookingOrigin::Backdated || $elapsed < 0 || $elapsed > $seconds) {
                throw new ProblemException(409, 'undo_expired', 'Diese Buchung lässt sich nicht mehr zurücknehmen. Bitte eine Korrektur beantragen.');
            }
            MonthLock::assertOpen($user->id, $booking->work_on);
            // Zeitpunkt nur vom Gerät belegt: eigener Grund, damit späte Stornos erkennbar bleiben
            $isLate = $booking->received_at->diffInSeconds($now) > $seconds;
            $booking->update(['cancelled_at' => $now, 'cancel_reason' => $isLate ? 'undone_offline' : 'undone']);

            return $booking;
        });
    }

    /**
     * Vergessenes Gehen nachtragen (TIM-F-06), auch nach Mitternacht für den Tag des Kommens.
     *
     * @return array{booking: Booking, created: bool}
     */
    public function backdateClockOut(User $user, string $id, CarbonImmutable $bookedAt, ?DeviceSession $device = null): array
    {
        return $this->serialized($user, function () use ($user, $id, $bookedAt, $device): array {
            $existing = Booking::query()->where('user_id', $user->id)->find($id);
            if ($existing !== null) {
                return ['booking' => $existing, 'created' => false];
            }
            $last = $this->last($user);
            if ($last === null || $last->booking_kind === BookingKind::ClockOut) {
                throw new ProblemException(409, 'nothing_open', 'Es gibt keine offene Buchung.');
            }
            $account = new TimeAccount($user);
            $first = $this->dayBookings($user, $last->work_on)[0];
            if ($bookedAt <= $last->booked_at || $bookedAt->isFuture() || $bookedAt > $first->booked_at->addHours((int) config('time.bookings.max_shift_hours'))) {
                throw new ProblemException(422, 'invalid_time', 'Die Zeit muss nach der letzten Buchung liegen, darf nicht in der Zukunft sein und höchstens '.config('time.bookings.max_shift_hours').' Stunden nach dem Kommen.');
            }
            if (LocalTime::daysBetween($last->work_on, $account->today()) > $account->rule($last->work_on)->max_backdate_days) {
                throw new ProblemException(422, 'backdate_expired', 'Der Tag liegt zu weit zurück. Bitte eine Korrektur beantragen.');
            }
            MonthLock::assertOpen($user->id, $last->work_on);
            $booking = new Booking([
                'user_id' => $user->id,
                'booking_type_id' => $last->booking_type_id,
                'device_session_id' => $device?->id,
                'booking_kind' => BookingKind::ClockOut,
                'booked_at' => $bookedAt,
                'work_on' => $last->work_on,
                'origin' => BookingOrigin::Backdated,
                'received_at' => CarbonImmutable::now(),
            ]);
            $booking->id = $id;
            $booking->save();

            return ['booking' => $booking, 'created' => true];
        });
    }

    public function last(User $user): ?Booking
    {
        return Booking::query()->where('user_id', $user->id)->whereNull('cancelled_at')
            ->orderByDesc('booked_at')->orderByDesc('created_at')->orderByDesc('id')->first();
    }

    /** @return list<Booking> */
    public function dayBookings(User $user, string $date): array
    {
        return array_values(Booking::query()->where('user_id', $user->id)->whereNull('cancelled_at')->where('work_on', $date)
            ->orderBy('booked_at')->orderBy('created_at')->orderBy('id')->get()->all());
    }

    /**
     * Arbeitstag einer neuen Buchung: beim Kommen der Kalendertag, sonst der Tag des letzten Kommens (auch über
     * Mitternacht). Die Buchungsart gilt vom Kommen bis zum Gehen.
     *
     * @return array{work_on: string, bookings: list<Booking>, booking_type_id: string|null}
     */
    private function dayFor(User $user, BookingKind $kind, CarbonImmutable $bookedAt): array
    {
        if ($kind === BookingKind::ClockIn) {
            $date = LocalTime::dateOf($bookedAt);

            return ['work_on' => $date, 'bookings' => $this->dayBookings($user, $date), 'booking_type_id' => null];
        }
        $clockIn = Booking::query()->where('user_id', $user->id)->whereNull('cancelled_at')->where('booking_kind', BookingKind::ClockIn)
            ->where('booked_at', '<=', $bookedAt)->orderByDesc('booked_at')->first();
        if ($clockIn === null || $clockIn->booked_at < $bookedAt->subHours((int) config('time.bookings.max_shift_hours'))) {
            throw new ProblemException(409, 'invalid_sequence', 'Zu dieser Buchung fehlt das Kommen.');
        }

        return ['work_on' => $clockIn->work_on, 'bookings' => $this->dayBookings($user, $clockIn->work_on), 'booking_type_id' => $clockIn->booking_type_id];
    }

    /** @param  list<Booking>  $bookings */
    private function assertSequence(array $bookings, BookingKind $kind, CarbonImmutable $bookedAt): void
    {
        $points = [...TimeAccount::points($bookings), new BookingPoint($kind, $bookedAt->getTimestamp())];
        usort($points, fn (BookingPoint $a, BookingPoint $b): int => $a->at <=> $b->at);
        if (! DayCalculator::isValidSequence($points)) {
            throw new ProblemException(409, 'invalid_sequence', '«'.$kind->label().'» passt nicht zu den übrigen Buchungen des Tages.');
        }
    }

    private function bookingType(?string $id): string
    {
        $query = BookingType::query()->where('is_active', true);
        $type = $id !== null ? $query->find($id) : $query->orderBy('sort_order')->first();

        return $type->id ?? throw new ProblemException(422, 'unknown_booking_type', 'Die Buchungsart gibt es nicht oder nicht mehr.');
    }

    /**
     * @template T
     *
     * @param  \Closure(): T  $callback
     * @return T
     */
    private function serialized(User $user, \Closure $callback): mixed
    {
        return DB::transaction(function () use ($user, $callback): mixed {
            User::query()->whereKey($user->id)->lockForUpdate()->value('id');

            return $callback();
        });
    }
}
