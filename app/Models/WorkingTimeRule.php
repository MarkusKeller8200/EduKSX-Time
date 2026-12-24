<?php

namespace App\Models;

/**
 * Arbeitszeitregel mit Gültigkeit: Tagessoll bei 100 %, gesetzliche Pause, Fristen.
 *
 * @property string $valid_from
 * @property int $daily_target_minutes
 * @property list<array{after_minutes: int, break_minutes: int}> $break_steps
 * @property int $undo_seconds
 * @property int $max_backdate_days
 */
class WorkingTimeRule extends TimeModel
{
    protected function casts(): array
    {
        return [
            'break_steps' => 'array',
        ];
    }
}
