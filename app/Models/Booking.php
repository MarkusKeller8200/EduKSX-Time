<?php

namespace App\Models;

use App\Enums\BookingKind;
use App\Enums\BookingOrigin;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Buchung. Die ID entsteht auf dem Gerät; eine Buchung wird storniert oder ersetzt, nie überschrieben.
 *
 * @property string $user_id
 * @property string $booking_type_id
 * @property string|null $device_session_id
 * @property string|null $replaces_id
 * @property string|null $booking_correction_id
 * @property BookingKind $booking_kind
 * @property CarbonImmutable $booked_at
 * @property string $work_on
 * @property BookingOrigin $origin
 * @property bool $is_offline
 * @property int $clock_offset_seconds
 * @property bool $is_clock_deviant
 * @property CarbonImmutable $received_at
 * @property CarbonImmutable|null $cancelled_at
 * @property string|null $cancel_reason
 * @property-read User $user
 * @property-read BookingType $bookingType
 */
class Booking extends TimeModel
{
    protected function casts(): array
    {
        return [
            'booking_kind' => BookingKind::class,
            'booked_at' => 'immutable_datetime',
            'origin' => BookingOrigin::class,
            'is_offline' => 'boolean',
            'is_clock_deviant' => 'boolean',
            'received_at' => 'immutable_datetime',
            'cancelled_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<BookingType, $this> */
    public function bookingType(): BelongsTo
    {
        return $this->belongsTo(BookingType::class);
    }
}
