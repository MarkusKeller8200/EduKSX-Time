<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Ferienguthaben je Kalenderjahr in Zehnteltagen (TIM-F-13).
 *
 * @property string $user_id
 * @property int $entitlement_year
 * @property int $entitlement_tenths
 * @property int $carried_over_tenths
 * @property-read User $user
 */
class VacationEntitlement extends TimeModel
{
    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
