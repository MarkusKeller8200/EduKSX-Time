<?php

namespace App\Time;

use Carbon\CarbonImmutable;

/** Kalendertage nach Ortszeit der Schule; Zeitpunkte bleiben UTC. */
final class LocalTime
{
    public static function zone(): string
    {
        return (string) config('time.timezone', 'Europe/Zurich');
    }

    public static function today(): string
    {
        return self::dateOf(CarbonImmutable::now());
    }

    public static function dateOf(CarbonImmutable $at): string
    {
        return $at->setTimezone(self::zone())->format('Y-m-d');
    }

    /** Gültiges Datum JJJJ-MM-TT? */
    public static function isDate(string $value): bool
    {
        return preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $part) === 1 && checkdate((int) $part[2], (int) $part[3], (int) $part[1]);
    }

    /** Anzeige TT.MM.JJJJ. */
    public static function format(string $date): string
    {
        return self::day($date)->format('d.m.Y');
    }

    /** Beginn eines Kalendertags als Zeitpunkt (UTC). */
    public static function startOf(string $date): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('!Y-m-d', $date, self::zone())->utc();
    }

    public static function addDays(string $date, int $days): string
    {
        return self::day($date)->addDays($days)->format('Y-m-d');
    }

    /** Wochentag nach ISO: 1 = Montag, 7 = Sonntag. */
    public static function weekday(string $date): int
    {
        return self::day($date)->dayOfWeekIso;
    }

    public static function monthStart(string $date): string
    {
        return substr($date, 0, 7).'-01';
    }

    public static function monthEnd(string $date): string
    {
        return self::day($date)->endOfMonth()->format('Y-m-d');
    }

    /** @return list<string> alle Tage von bis (einschliesslich) */
    public static function range(string $from, string $until): array
    {
        $days = [];
        for ($day = self::day($from); $day->format('Y-m-d') <= $until; $day = $day->addDay()) {
            $days[] = $day->format('Y-m-d');
        }

        return $days;
    }

    public static function daysBetween(string $from, string $until): int
    {
        return (int) self::day($from)->diffInDays(self::day($until));
    }

    /** Kalenderrechnung ohne Zeitzone, damit die Zeitumstellung keine Tage verschiebt. */
    private static function day(string $date): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('!Y-m-d', $date, 'UTC');
    }
}
