<?php

namespace App\Time;

use App\Enums\CalendarDayKind;
use App\Models\CalendarDay;

/**
 * Feiertage im Kanton Zürich für die Einrichtung des Kalenders (TIM-F-15): gesetzliche Ruhetage nach dem
 * Ruhetags- und Ladenöffnungsgesetz (RLG), dazu der Berchtoldstag als Vorschlag.
 * Massgebend ist der Kalender in der Datenbank, den die Schulverwaltung anpasst (ZU PRÜFEN je Schule).
 */
final class PublicHolidays
{
    /** @return array<string, string> Datum → Name */
    public static function forYear(int $year): array
    {
        $easter = self::easterSunday($year);
        $days = [
            "{$year}-01-01" => 'Neujahrstag',
            "{$year}-01-02" => 'Berchtoldstag',
            LocalTime::addDays($easter, -2) => 'Karfreitag',
            LocalTime::addDays($easter, 1) => 'Ostermontag',
            "{$year}-05-01" => 'Tag der Arbeit',
            LocalTime::addDays($easter, 39) => 'Auffahrt',
            LocalTime::addDays($easter, 50) => 'Pfingstmontag',
            "{$year}-08-01" => 'Bundesfeiertag',
            "{$year}-12-25" => 'Weihnachtstag',
            "{$year}-12-26" => 'Stephanstag',
        ];
        ksort($days);

        return $days;
    }

    /** Feiertage eines Jahres in den Kalender eintragen; bestehende Einträge bleiben. Gibt die Anzahl neuer zurück. */
    public static function store(int $year): int
    {
        $created = 0;
        foreach (self::forYear($year) as $date => $name) {
            $day = CalendarDay::query()->firstOrCreate(
                ['starts_on' => $date, 'kind' => CalendarDayKind::PublicHoliday],
                ['ends_on' => $date, 'name' => $name, 'target_percent' => 0],
            );
            $created += $day->wasRecentlyCreated ? 1 : 0;
        }

        return $created;
    }

    /** Ostersonntag nach dem gregorianischen Kalender (Algorithmus von Meeus/Jones/Butcher). */
    public static function easterSunday(int $year): string
    {
        $a = $year % 19;
        $b = intdiv($year, 100);
        $c = $year % 100;
        $h = (19 * $a + $b - intdiv($b, 4) - intdiv($b - intdiv($b + 8, 25) + 1, 3) + 15) % 30;
        $l = (32 + 2 * ($b % 4) + 2 * intdiv($c, 4) - $h - $c % 4) % 7;
        $m = intdiv($a + 11 * $h + 22 * $l, 451);
        $sum = $h + $l - 7 * $m + 114;

        return sprintf('%04d-%02d-%02d', $year, intdiv($sum, 31), $sum % 31 + 1);
    }
}
