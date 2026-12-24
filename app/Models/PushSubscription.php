<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Push-Adresse eines verbundenen Geräts mit den Zeiten der Mittagshinweise (TIM-F-18). Adresse und Schlüssel liegen
 * verschlüsselt in der Datenbank.
 *
 * @property string $user_id
 * @property string $device_session_id
 * @property string $endpoint
 * @property string $endpoint_hash
 * @property string $public_key
 * @property string $auth_token
 * @property int $lunch_minute
 * @property int $lunch_length_minutes
 * @property bool $has_sound
 * @property string|null $start_sent_on
 * @property string|null $end_sent_booking_id
 * @property-read User $user
 * @property-read DeviceSession $deviceSession
 */
class PushSubscription extends TimeModel
{
    protected $hidden = ['endpoint', 'endpoint_hash', 'public_key', 'auth_token'];

    protected function casts(): array
    {
        return [
            'endpoint' => 'encrypted',
            'public_key' => 'encrypted',
            'auth_token' => 'encrypted',
            'lunch_minute' => 'integer',
            'lunch_length_minutes' => 'integer',
            'has_sound' => 'boolean',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<DeviceSession, $this> */
    public function deviceSession(): BelongsTo
    {
        return $this->belongsTo(DeviceSession::class);
    }
}
