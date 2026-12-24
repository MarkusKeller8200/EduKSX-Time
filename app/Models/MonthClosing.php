<?php

namespace App\Models;

use App\Enums\MonthStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Monatsabschluss mit eingefrorenen Werten (TIM-F-14).
 *
 * @property string $user_id
 * @property string $month_on
 * @property MonthStatus $status
 * @property int $target_minutes
 * @property int $actual_minutes
 * @property int $absence_minutes
 * @property int $adjustment_minutes
 * @property int $carried_minutes
 * @property int $total_minutes
 * @property int $vacation_taken_tenths
 * @property int $vacation_remaining_tenths
 * @property CarbonImmutable $submitted_at
 * @property string|null $decided_by_id
 * @property CarbonImmutable|null $decided_at
 * @property string|null $decision_note
 * @property-read User $user
 */
class MonthClosing extends TimeModel
{
    protected function casts(): array
    {
        return [
            'status' => MonthStatus::class,
            'submitted_at' => 'immutable_datetime',
            'decided_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
