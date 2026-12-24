<?php

namespace App\Time;

use App\Enums\MonthStatus;
use App\Models\MonthClosing;
use App\Models\SupervisorAssignment;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\ModelNotFoundException;

/** Team einer vorgesetzten Person nach den heute gültigen Zuordnungen (TI7). */
final class Team
{
    /** @return list<string> */
    public static function memberIds(User $supervisor): array
    {
        /** @var list<string> $ids */
        $ids = self::current($supervisor)->distinct()->pluck('user_id')->all();

        return $ids;
    }

    /**
     * Person im eigenen Team und ein Monat, der in die Zuordnung fällt oder noch auf den Entscheid wartet; sonst 404
     * (verrät nicht, ob es sie gibt). Was vor der Zuordnung war, geht die vorgesetzte Person nichts an.
     */
    public static function member(User $supervisor, string $userId, string $monthOn): User
    {
        $isOpen = fn (): bool => MonthClosing::query()->where('user_id', $userId)->where('month_on', $monthOn)->where('status', MonthStatus::Submitted)->exists();
        if (! in_array($userId, self::memberIds($supervisor), true) || ($monthOn < self::firstMonth($supervisor, $userId) && ! $isOpen())) {
            throw (new ModelNotFoundException)->setModel(User::class);
        }

        return User::query()->inOrganization()->findOrFail($userId);
    }

    /** Erster Monat, den die laufende Zuordnung abdeckt. */
    public static function firstMonth(User $supervisor, string $userId): string
    {
        return LocalTime::monthStart((string) self::current($supervisor)->where('user_id', $userId)->min('valid_from'));
    }

    /**
     * Abschlüsse des Teams: offene immer, entschiedene nur aus der Zeit der Zuordnung.
     *
     * @param  Builder<MonthClosing>  $query
     * @return Builder<MonthClosing>
     */
    public static function closings(User $supervisor, Builder $query): Builder
    {
        $starts = self::current($supervisor)->get()->groupBy('user_id')->map(fn ($rows): string => LocalTime::monthStart((string) $rows->min('valid_from')));

        return $query->whereIn('user_id', $starts->keys())->where(function (Builder $visible) use ($starts): void {
            $visible->where('status', MonthStatus::Submitted);
            foreach ($starts as $userId => $month) {
                $visible->orWhere(fn (Builder $own) => $own->where('user_id', $userId)->where('month_on', '>=', $month));
            }
        });
    }

    /** @return Builder<SupervisorAssignment> */
    private static function current(User $supervisor): Builder
    {
        $today = LocalTime::today();

        return SupervisorAssignment::query()->where('supervisor_id', $supervisor->id)->where('valid_from', '<=', $today)
            ->where(fn (Builder $query) => $query->whereNull('valid_until')->orWhere('valid_until', '>=', $today));
    }
}
