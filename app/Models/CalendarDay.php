<?php

namespace App\Models;

use App\Enums\CalendarDayKind;

/**
 * Feiertag, freier Tag oder Schulferien mit Anteil am Soll (TIM-F-15).
 *
 * @property string $starts_on
 * @property string $ends_on
 * @property string $name
 * @property CalendarDayKind $kind
 * @property int $target_percent
 */
class CalendarDay extends TimeModel
{
    protected function casts(): array
    {
        return [
            'kind' => CalendarDayKind::class,
        ];
    }
}
