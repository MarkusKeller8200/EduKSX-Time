<?php

namespace App\Models;

use App\Enums\AdjustmentKind;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Saldovortrag zum Stichtag oder Ausgleich (TIM-F-13, TI6).
 *
 * @property string $user_id
 * @property string $effective_on
 * @property AdjustmentKind $adjustment_kind
 * @property int $minutes
 * @property string $reason
 * @property-read User $user
 */
class BalanceAdjustment extends TimeModel
{
    protected function casts(): array
    {
        return [
            'adjustment_kind' => AdjustmentKind::class,
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
