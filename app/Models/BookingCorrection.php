<?php

namespace App\Models;

use App\Enums\CorrectionStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Antrag, die Buchungen eines Tages zu korrigieren (TIM-F-12). Bestätigt ersetzt er die Buchungen des Tages.
 *
 * @property string $user_id
 * @property string $work_on
 * @property list<array{booking_kind: string, booked_at: string, booking_type_id: string}> $proposed_bookings
 * @property string $reason
 * @property CorrectionStatus $status
 * @property string|null $decided_by_id
 * @property CarbonImmutable|null $decided_at
 * @property string|null $decision_note
 * @property-read User $user
 */
class BookingCorrection extends TimeModel
{
    protected function casts(): array
    {
        return [
            'proposed_bookings' => 'array',
            'status' => CorrectionStatus::class,
            'decided_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
