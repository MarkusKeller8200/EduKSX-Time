<?php

namespace App\Models;

/**
 * Buchungsart, vor dem Kommen gewählt (TIM-F-01).
 *
 * @property string $type_key
 * @property string $name
 * @property string $symbol
 * @property int $sort_order
 * @property bool $is_active
 */
class BookingType extends TimeModel
{
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }
}
