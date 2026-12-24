<?php

namespace App\Time;

use App\Enums\BookingKind;

/**
 * Tagesberechnung als reine Funktion (KONZEPT-TIME §6, Vorlage `segmentieren` und `auswertung` des Prototyps). Dieselbe
 * Berechnung läuft offline in resources/js/time/calculate.ts; beide prüfen tests/fixtures/day-calculation.json.
 *
 * Gesetzliche Pause (TI2): Sobald eine Stufe erreicht ist (Vorgabe 5 Stunden Arbeit), zählen so viele Minuten nicht als
 * Arbeit, wie die Stufe verlangt, vermindert um alle gestempelten Pausen des Tages, auch spätere und die laufende.
 */
final class DayCalculator
{
    /**
     * @param  list<BookingPoint>  $points  aktive Buchungen des Arbeitstags, nach Zeit geordnet
     * @param  list<array{after_minutes: int, break_minutes: int}>  $breakSteps
     * @param  int|null  $now  Zeitpunkt für den laufenden Block; null = Tag ist vorbei, ein offener Block zählt nicht
     */
    public static function calculate(array $points, array $breakSteps, ?int $now = null): DayResult
    {
        [$blocks, $openFrom, $breakFrom] = self::blocks($points);
        if ($openFrom !== null && $now !== null) {
            $blocks[] = [$openFrom, max($openFrom, $now)];
        }
        $runningBreak = $breakFrom !== null && $now !== null ? max(0, $now - $breakFrom) : 0;

        return self::segments($blocks, $breakSteps, $runningBreak, $openFrom !== null || $breakFrom !== null);
    }

    /**
     * Wann ist das Soll erreicht, wenn ab jetzt ohne Unterbruch gearbeitet wird? null ohne Soll oder ohne offene Buchung.
     *
     * @param  list<BookingPoint>  $points
     * @param  list<array{after_minutes: int, break_minutes: int}>  $breakSteps
     */
    public static function targetReachedAt(array $points, array $breakSteps, int $targetMinutes, int $now): ?int
    {
        [$blocks, $openFrom, $breakFrom] = self::blocks($points);
        if ($targetMinutes <= 0 || ($openFrom === null && $breakFrom === null)) {
            return null;
        }
        $blocks[] = [$openFrom ?? max($now, (int) $breakFrom), max($now, $openFrom ?? $breakFrom) + 86400];
        $sum = 0;
        foreach (self::segments($blocks, $breakSteps, 0, true)->segments as $segment) {
            if ($segment->type !== Segment::WORK) {
                continue;
            }
            if ($sum + $segment->seconds() >= $targetMinutes * 60) {
                return $segment->from + $targetMinutes * 60 - $sum;
            }
            $sum += $segment->seconds();
        }

        return null;
    }

    /**
     * Folgt die Reihenfolge der Buchungen dem Ablauf Kommen, Pause, Pause beenden, Gehen?
     *
     * @param  list<BookingPoint>  $points
     */
    public static function isValidSequence(array $points): bool
    {
        $previous = null;
        foreach ($points as $point) {
            if (! in_array($point->kind, self::allowedAfter($previous?->kind), true) || ($previous !== null && $point->at < $previous->at)) {
                return false;
            }
            $previous = $point;
        }

        return true;
    }

    /** @return list<BookingKind> */
    public static function allowedAfter(?BookingKind $kind): array
    {
        return match ($kind) {
            null, BookingKind::ClockOut => [BookingKind::ClockIn],
            BookingKind::ClockIn, BookingKind::BreakEnd => [BookingKind::BreakStart, BookingKind::ClockOut],
            BookingKind::BreakStart => [BookingKind::BreakEnd, BookingKind::ClockOut],
        };
    }

    /**
     * Arbeitsblöcke von bis; dazu der Beginn eines offenen Blocks bzw. einer offenen Pause.
     *
     * @param  list<BookingPoint>  $points
     * @return array{0: list<array{0: int, 1: int}>, 1: int|null, 2: int|null}
     */
    private static function blocks(array $points): array
    {
        $blocks = [];
        $workFrom = null;
        $breakFrom = null;
        foreach ($points as $point) {
            if ($point->kind === BookingKind::ClockIn || $point->kind === BookingKind::BreakEnd) {
                $workFrom = $point->at;
                $breakFrom = null;

                continue;
            }
            if ($workFrom !== null) {
                $blocks[] = [$workFrom, max($workFrom, $point->at)];
                $workFrom = null;
            }
            $breakFrom = $point->kind === BookingKind::BreakStart ? $point->at : null;
        }

        return [$blocks, $workFrom, $breakFrom];
    }

    /**
     * @param  list<array{0: int, 1: int}>  $blocks
     * @param  list<array{after_minutes: int, break_minutes: int}>  $breakSteps
     */
    private static function segments(array $blocks, array $breakSteps, int $runningBreak, bool $isOpen): DayResult
    {
        $stamped = $runningBreak;
        foreach ($blocks as $i => [$from]) {
            $stamped += $i > 0 ? max(0, $from - $blocks[$i - 1][1]) : 0;
        }
        $segments = [];
        $work = 0;
        $legal = 0;
        $previous = null;
        foreach ($blocks as [$from, $until]) {
            if ($previous !== null && $from > $previous) {
                $segments[] = new Segment(Segment::BREAK, $previous, $from);
            }
            $cursor = $from;
            while ($cursor < $until) {
                $missing = self::requiredBreak($breakSteps, $work) - $stamped - $legal;
                if ($missing > 0) {
                    $end = min($until, $cursor + $missing);
                    $segments[] = new Segment(Segment::LEGAL_BREAK, $cursor, $end);
                    $legal += $end - $cursor;
                } else {
                    $next = self::nextStep($breakSteps, $work);
                    $end = $next === null ? $until : min($until, $cursor + $next - $work);
                    $segments[] = new Segment(Segment::WORK, $cursor, $end);
                    $work += $end - $cursor;
                }
                $cursor = $end;
            }
            $previous = $until;
        }

        return new DayResult(self::merge($segments), $work, $stamped, $legal, $isOpen);
    }

    /** @param  list<array{after_minutes: int, break_minutes: int}>  $steps */
    private static function requiredBreak(array $steps, int $work): int
    {
        $required = 0;
        foreach ($steps as $step) {
            if ($work >= $step['after_minutes'] * 60) {
                $required = max($required, $step['break_minutes'] * 60);
            }
        }

        return $required;
    }

    /** @param  list<array{after_minutes: int, break_minutes: int}>  $steps */
    private static function nextStep(array $steps, int $work): ?int
    {
        $next = null;
        foreach ($steps as $step) {
            $after = $step['after_minutes'] * 60;
            if ($after > $work && ($next === null || $after < $next)) {
                $next = $after;
            }
        }

        return $next;
    }

    /**
     * Angrenzende Abschnitte gleicher Art zusammenfassen.
     *
     * @param  list<Segment>  $segments
     * @return list<Segment>
     */
    private static function merge(array $segments): array
    {
        $merged = [];
        foreach ($segments as $segment) {
            $last = end($merged);
            if ($last !== false && $last->type === $segment->type && $last->until === $segment->from) {
                array_pop($merged);
                $segment = new Segment($segment->type, $last->from, $segment->until);
            }
            $merged[] = $segment;
        }

        return $merged;
    }
}
