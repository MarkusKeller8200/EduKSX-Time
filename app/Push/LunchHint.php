<?php

namespace App\Push;

use App\Enums\BookingKind;
use App\Models\Booking;
use Carbon\CarbonImmutable;

/**
 * Welcher Mittagshinweis ist fällig? Gleiche Regel wie resources/js/stamping/reminders.ts; beide prüfen dieselben
 * Beispiele (tests/fixtures/lunch-hints.json).
 */
enum LunchHint: string
{
    case Start = 'lunch_start';
    case End = 'lunch_end';

    private const VALID_MINUTES = 30;

    private const EARLY_MINUTES = 60;

    private const LATE_MINUTES = 120;

    /**
     * @param  list<Booking>  $bookings  gültige Buchungen des heutigen Arbeitstags, nach Zeit geordnet
     * @param  CarbonImmutable  $start  gewählter Beginn der Mittagspause heute
     */
    public static function due(array $bookings, CarbonImmutable $start, int $lengthMinutes, CarbonImmutable $now): ?self
    {
        $last = $bookings === [] ? null : $bookings[count($bookings) - 1];
        if ($last === null || $last->booking_kind === BookingKind::ClockOut) {
            return null;
        }
        $isLunch = fn (Booking $booking): bool => $booking->booked_at >= $start->subMinutes(self::EARLY_MINUTES) && $booking->booked_at <= $start->addMinutes(self::LATE_MINUTES);
        if ($last->booking_kind === BookingKind::BreakStart) {
            $end = $last->booked_at->addMinutes($lengthMinutes);

            return $isLunch($last) && self::isWithin($end, $now) ? self::End : null;
        }
        $hasStarted = false;
        foreach ($bookings as $booking) {
            if (in_array($booking->booking_kind, [BookingKind::BreakStart, BookingKind::ClockOut], true) && $isLunch($booking)) {
                return null;
            }
            $hasStarted = $hasStarted || ($booking->booking_kind === BookingKind::ClockIn && $booking->booked_at < $start);
        }

        return $hasStarted && self::isWithin($start, $now) ? self::Start : null;
    }

    private static function isWithin(CarbonImmutable $from, CarbonImmutable $now): bool
    {
        return $now >= $from && $now < $from->addMinutes(self::VALID_MINUTES);
    }
}
