<?php

namespace App\Models;

use App\Enums\AnnualCategory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Geleistete Zeit einer Lehrperson je Bereich (TIM-F-17).
 *
 * @property string $user_id
 * @property string $worked_on
 * @property AnnualCategory $category
 * @property int $minutes
 * @property string|null $remark
 * @property-read User $user
 */
class AnnualWorkEntry extends TimeModel
{
    protected function casts(): array
    {
        return [
            'category' => AnnualCategory::class,
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
