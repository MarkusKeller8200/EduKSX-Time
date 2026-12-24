<?php

namespace App\Time;

use App\Models\SupervisorAssignment;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;

/** Team einer vorgesetzten Person nach den heute gültigen Zuordnungen (TI7). */
final class Team
{
    /** @return list<string> */
    public static function memberIds(User $supervisor): array
    {
        $today = LocalTime::today();

        /** @var list<string> $ids */
        $ids = SupervisorAssignment::query()->where('supervisor_id', $supervisor->id)
            ->where('valid_from', '<=', $today)
            ->where(fn ($query) => $query->whereNull('valid_until')->orWhere('valid_until', '>=', $today))
            ->distinct()->pluck('user_id')->all();

        return $ids;
    }

    /** Person im eigenen Team, sonst 404 (verrät nicht, ob es sie gibt). */
    public static function member(User $supervisor, string $userId): User
    {
        if (! in_array($userId, self::memberIds($supervisor), true)) {
            throw (new ModelNotFoundException)->setModel(User::class);
        }

        return User::query()->inOrganization()->findOrFail($userId);
    }
}
