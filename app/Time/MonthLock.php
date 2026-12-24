<?php

namespace App\Time;

use App\Enums\MonthStatus;
use App\Models\MonthClosing;
use EduKSX\Core\Problem\ProblemException;

/** Eingereichte und visierte Monate sind gesperrt (TIM-F-14). */
final class MonthLock
{
    public static function isLocked(string $userId, string $from, ?string $until = null): bool
    {
        return MonthClosing::query()->where('user_id', $userId)
            ->whereIn('status', [MonthStatus::Submitted, MonthStatus::Approved])
            ->whereBetween('month_on', [LocalTime::monthStart($from), LocalTime::monthStart($until ?? $from)])
            ->exists();
    }

    public static function assertOpen(string $userId, string $from, ?string $until = null): void
    {
        if (self::isLocked($userId, $from, $until)) {
            throw new ProblemException(409, 'month_locked', 'Der Monat ist eingereicht oder visiert. Zum Ändern muss ihn die vorgesetzte Person zurückgeben.');
        }
    }
}
