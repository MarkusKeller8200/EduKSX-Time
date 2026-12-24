<?php

namespace App\Http\Controllers\Pages;

use App\Http\Controllers\Controller;
use App\Http\Present;
use App\Models\Absence;
use App\Models\BookingCorrection;
use App\Models\BookingType;
use App\Models\MonthClosing;
use App\Models\User;
use App\Time\LocalTime;
use App\Time\Team;
use App\Time\TimeAccount;
use EduKSX\Core\Data\Actor;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Database\Eloquent\Collection;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Team der vorgesetzten Person (TIM-F-14, TIM-F-15). Die Übersicht zeigt nur «abwesend» ohne Grund (TIM-P-03); den
 * Grund sieht die vorgesetzte Person beim Antrag, den sie entscheidet, und im Monat, den sie visiert.
 */
class TeamPages extends Controller
{
    private const DAYS = 14;

    public function index(): Response
    {
        $members = $this->members();
        $names = $members->pluck('name', 'id');
        $today = LocalTime::today();
        $until = LocalTime::addDays($today, self::DAYS - 1);
        $absences = Absence::query()->whereIn('user_id', $names->keys())->whereIn('status', ['approved', 'recorded'])->where('valid_from', '<=', $until)->where('valid_until', '>=', $today)->get();
        $named = fn (string $userId): array => ['user' => ['id' => $userId, 'name' => $names[$userId]]];

        return Inertia::render('team/index', [
            'days' => array_map(fn (int $i): string => LocalTime::addDays($today, $i), range(0, self::DAYS - 1)),
            'members' => $members->map(fn (User $member): array => [
                'id' => $member->id,
                'name' => $member->name,
                'absences' => $absences->where('user_id', $member->id)->map(fn (Absence $absence): array => ['valid_from' => $absence->valid_from, 'valid_until' => $absence->valid_until, 'half_day' => $absence->half_day?->value])->values()->all(),
            ])->all(),
            'openAbsences' => Absence::query()->with('absenceType')->whereIn('user_id', $names->keys())->where('status', 'requested')->orderBy('valid_from')->get()->map(fn (Absence $absence): array => [...Present::absence($absence), ...$named($absence->user_id)])->all(),
            'openCorrections' => BookingCorrection::query()->whereIn('user_id', $names->keys())->where('status', 'requested')->orderBy('work_on')->get()->map(function (BookingCorrection $correction) use ($named, $members): array {
                $member = $members->firstWhere('id', $correction->user_id);

                return [...Present::correction($correction), ...$named($correction->user_id), 'current' => $member !== null ? Present::day((new TimeAccount($member))->day($correction->work_on))['bookings'] : []];
            })->all(),
            'openClosings' => MonthClosing::query()->whereIn('user_id', $names->keys())->where('status', 'submitted')->orderBy('month_on')->get()->map(fn (MonthClosing $closing): array => [...Present::closing($closing), ...$named($closing->user_id)])->all(),
        ]);
    }

    /** Monat eines Teammitglieds; jede Einsicht steht im Sicherheitsprotokoll (TIM-P-05). */
    public function member(string $user, ?string $month = null): Response
    {
        $month ??= substr(LocalTime::today(), 0, 7);
        $member = Team::member($this->me(), $user, $month.'-01');
        SecurityLog::record('team.month_viewed', $member->organization_id, ['user_id' => $member->id, 'month' => $month], null, new Actor('user', $this->me()->id));

        return Inertia::render('team/monat', [
            'member' => ['id' => $member->id, 'name' => $member->name],
            'month' => Present::month((new TimeAccount($member))->month($month.'-01')),
            'firstMonth' => substr(Team::firstMonth($this->me(), $member->id), 0, 7),
            'currentMonth' => substr(LocalTime::today(), 0, 7),
            'bookingTypes' => BookingType::query()->orderBy('sort_order')->get()->map(Present::bookingType(...))->all(),
        ]);
    }

    /** @return Collection<int, User> */
    private function members(): Collection
    {
        return User::query()->inOrganization()->whereIn('id', Team::memberIds($this->me()))->orderBy('name')->get();
    }
}
