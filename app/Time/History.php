<?php

namespace App\Time;

use App\Http\Present;
use App\Models\User;

/** Verlauf: laufende Woche und letzte 14 Tage (TIM-F-08), dazu der Saldo bis gestern. */
final class History
{
    public const DAYS = 14;

    /** @return array<string, mixed> */
    public static function for(User $user): array
    {
        $account = new TimeAccount($user);
        $today = $account->today();
        $monday = LocalTime::addDays($today, 1 - LocalTime::weekday($today));
        $days = $account->days(LocalTime::addDays($today, 1 - self::DAYS), $today);
        $week = array_filter($days, fn (DayRecord $day): bool => $day->date >= $monday);
        $schedule = $account->schedule($today);

        return [
            'week' => [
                'actual_minutes' => array_sum(array_map(fn (DayRecord $day): int => $day->actualMinutes() + $day->absenceMinutes, $week)),
                'target_minutes' => array_sum(array_map(fn (DayRecord $day): int => $day->targetMinutes, $week)),
                'balance_minutes' => array_sum(array_map(fn (DayRecord $day): int => $day->balanceMinutes(), $week)),
            ],
            'balance_until_yesterday_minutes' => $account->balanceAt(LocalTime::addDays($today, -1)),
            'schedule' => $schedule !== null ? Present::schedule($schedule) : null,
            'days' => array_map(Present::day(...), array_reverse($days)),
        ];
    }
}
