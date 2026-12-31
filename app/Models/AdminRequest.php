<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Antrag auf die Rolle «Administration» (App\Auth\AdminRequests). `access_version` hält den Zugang beim Antrag fest: Greift
 * danach jemand in das Konto ein, gilt der Antrag nicht mehr.
 *
 * @property string $user_id
 * @property string $requested_by_id
 * @property string $access_version
 * @property CarbonImmutable $expires_at
 * @property-read User $user
 * @property-read User $requestedBy
 */
class AdminRequest extends TimeModel
{
    protected function casts(): array
    {
        return ['expires_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<User, $this> */
    public function requestedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by_id');
    }
}
