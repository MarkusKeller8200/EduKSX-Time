<?php

namespace App\Time;

use App\Enums\AbsenceStatus;
use App\Enums\HalfDay;
use App\Models\Absence;
use App\Models\AbsenceType;
use App\Models\User;
use Carbon\CarbonImmutable;
use EduKSX\Core\Problem\ProblemException;
use Illuminate\Support\Facades\DB;

/** Abwesenheiten beantragen bzw. erfassen, zurückziehen und entscheiden (TIM-F-11). */
final class AbsenceService
{
    public function request(User $user, AbsenceType $type, string $from, string $until, ?HalfDay $halfDay, ?string $remark): Absence
    {
        return DB::transaction(function () use ($user, $type, $from, $until, $halfDay, $remark): Absence {
            User::query()->whereKey($user->id)->lockForUpdate()->value('id');
            if ($type->is_sensitive && $remark !== null) {
                throw ProblemException::common(422, 'validation_failed', 'Bei dieser Art ist keine Bemerkung möglich, damit keine Angaben zur Gesundheit entstehen.', [], ['remark' => ['Keine Bemerkung bei «'.$type->name.'».']]);
            }
            MonthLock::assertOpen($user->id, $from, $until);
            $overlap = Absence::query()->where('user_id', $user->id)
                ->whereIn('status', [AbsenceStatus::Requested, AbsenceStatus::Approved, AbsenceStatus::Recorded])
                ->where('valid_from', '<=', $until)->where('valid_until', '>=', $from)->get()
                // zwei verschiedene halbe Tage am selben Datum schliessen sich nicht aus
                ->contains(fn (Absence $other): bool => $halfDay === null || $other->half_day === null || $other->half_day === $halfDay);
            if ($overlap) {
                throw new ProblemException(409, 'absence_overlap', 'In diesem Zeitraum besteht schon eine Abwesenheit.');
            }

            return Absence::query()->create([
                'user_id' => $user->id,
                'absence_type_id' => $type->id,
                'valid_from' => $from,
                'valid_until' => $until,
                'half_day' => $halfDay,
                'status' => $type->needs_approval ? AbsenceStatus::Requested : AbsenceStatus::Recorded,
                'remark' => $remark,
            ]);
        });
    }

    /** Zurückziehen, solange der Monat offen ist; eine bewilligte Abwesenheit nur, wenn sie noch nicht begonnen hat. */
    public function withdraw(Absence $absence): void
    {
        MonthLock::assertOpen($absence->user_id, $absence->valid_from, $absence->valid_until);
        $isOpen = in_array($absence->status, [AbsenceStatus::Requested, AbsenceStatus::Recorded], true)
            || ($absence->status === AbsenceStatus::Approved && $absence->valid_from > LocalTime::today());
        if (! $isOpen) {
            throw new ProblemException(409, 'absence_not_open', 'Diese Abwesenheit lässt sich nicht mehr zurückziehen. Bitte an die vorgesetzte Person wenden.');
        }
        $absence->update(['status' => AbsenceStatus::Cancelled]);
    }

    /** Entscheid der vorgesetzten Person; eine bewilligte Abwesenheit kann sie auch wieder ablehnen. */
    public function decide(Absence $absence, User $supervisor, bool $approve, ?string $note): void
    {
        $allowed = $absence->status === AbsenceStatus::Requested || (! $approve && $absence->status === AbsenceStatus::Approved);
        if (! $allowed) {
            throw new ProblemException(409, 'already_decided', 'Dieser Antrag ist nicht mehr offen.');
        }
        MonthLock::assertOpen($absence->user_id, $absence->valid_from, $absence->valid_until);
        $absence->update([
            'status' => $approve ? AbsenceStatus::Approved : AbsenceStatus::Rejected,
            'decided_by_id' => $supervisor->id,
            'decided_at' => CarbonImmutable::now(),
            'decision_note' => $note,
        ]);
    }
}
