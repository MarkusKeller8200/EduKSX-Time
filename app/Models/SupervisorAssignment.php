<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Vorgesetzte Person mit Gültigkeit (TI7).
 *
 * @property string $user_id
 * @property string $supervisor_id
 * @property string $valid_from
 * @property string|null $valid_until
 * @property-read User $user
 * @property-read User $supervisor
 */
class SupervisorAssignment extends TimeModel
{
    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<User, $this> */
    public function supervisor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'supervisor_id');
    }
}
