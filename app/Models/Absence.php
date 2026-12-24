<?php

namespace App\Models;

use App\Enums\AbsenceStatus;
use App\Enums\HalfDay;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Abwesenheit einer Person (TIM-F-11).
 *
 * @property string $user_id
 * @property string $absence_type_id
 * @property string $valid_from
 * @property string $valid_until
 * @property HalfDay|null $half_day
 * @property AbsenceStatus $status
 * @property string|null $remark
 * @property string|null $decided_by_id
 * @property CarbonImmutable|null $decided_at
 * @property string|null $decision_note
 * @property-read User $user
 * @property-read AbsenceType $absenceType
 */
class Absence extends TimeModel
{
    protected function casts(): array
    {
        return [
            'half_day' => HalfDay::class,
            'status' => AbsenceStatus::class,
            'decided_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<AbsenceType, $this> */
    public function absenceType(): BelongsTo
    {
        return $this->belongsTo(AbsenceType::class);
    }
}
