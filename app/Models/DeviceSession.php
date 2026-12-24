<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Gerätesitzung fürs Stempeln (TI4): lange gültig, je Gerät widerrufbar, kleinstes Recht.
 *
 * @property string $user_id
 * @property string $installation_id
 * @property string $label
 * @property string $token_hash
 * @property string|null $last_used_on
 * @property CarbonImmutable $expires_at
 * @property CarbonImmutable|null $revoked_at
 * @property-read User $user
 */
class DeviceSession extends TimeModel
{
    protected $hidden = ['token_hash'];

    protected function casts(): array
    {
        return [
            'expires_at' => 'immutable_datetime',
            'revoked_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
