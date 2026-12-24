<?php

namespace App\Models;

use App\Enums\EmploymentGroup;
use App\Enums\ScheduleSource;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Arbeitsmodell einer Person mit Gültigkeit (TIM-F-10). Pensum in Hundertstelprozent, 10000 = 100 %.
 *
 * @property string $user_id
 * @property string $valid_from
 * @property string|null $valid_until
 * @property EmploymentGroup $employment_group
 * @property int $workload_basis_points
 * @property string|null $job_title
 * @property list<int> $workdays
 * @property int|null $daily_target_minutes
 * @property bool $is_off_in_school_holidays
 * @property ScheduleSource $source
 * @property string|null $staffing_release_id
 * @property-read User $user
 */
class WorkSchedule extends TimeModel
{
    protected function casts(): array
    {
        return [
            'employment_group' => EmploymentGroup::class,
            'workdays' => 'array',
            'is_off_in_school_holidays' => 'boolean',
            'source' => ScheduleSource::class,
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
