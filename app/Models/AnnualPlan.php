<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Jahresarbeitszeit einer Lehrperson je Schuljahr und Bereich (TIM-F-17).
 *
 * @property string $user_id
 * @property string $starts_on
 * @property string $ends_on
 * @property int $teaching_minutes
 * @property int $school_minutes
 * @property int $collaboration_minutes
 * @property int $training_minutes
 * @property int $carried_minutes
 * @property-read User $user
 */
class AnnualPlan extends TimeModel
{
    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
