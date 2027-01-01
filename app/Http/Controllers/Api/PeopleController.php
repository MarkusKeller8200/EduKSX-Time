<?php

namespace App\Http\Controllers\Api;

use App\Enums\AdjustmentKind;
use App\Enums\EmploymentGroup;
use App\Enums\ScheduleSource;
use App\Http\Controllers\Controller;
use App\Http\Present;
use App\Models\AnnualPlan;
use App\Models\BalanceAdjustment;
use App\Models\MonthClosing;
use App\Models\SupervisorAssignment;
use App\Models\User;
use App\Models\VacationEntitlement;
use App\Models\WorkSchedule;
use App\Time\LocalTime;
use App\Time\MonthLock;
use App\Time\OpeningImport;
use EduKSX\Core\Data\Actor;
use EduKSX\Core\Http\CursorPagination;
use EduKSX\Core\Http\ETag;
use EduKSX\Core\Problem\ProblemException;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Angaben je Person durch die Schulverwaltung: Arbeitsmodell, Ferienguthaben, Saldovortrag, vorgesetzte Person und
 * Jahresplan. Einzelne Buchungen und Abwesenheiten sieht die Schulverwaltung nicht (Datenminimierung).
 */
class PeopleController extends Controller
{
    public function schedules(Request $request): JsonResponse
    {
        $data = $request->validate(['user_id' => ['nullable', 'uuid']]);
        $query = WorkSchedule::query()->when($data['user_id'] ?? null, fn ($q, $id) => $q->where('user_id', $id));

        return $this->json(CursorPagination::paginate($query, $request, ['valid_from'], '-valid_from', Present::schedule(...)));
    }

    /** Neues Arbeitsmodell; ein laufendes endet am Vortag. */
    public function storeSchedule(Request $request): JsonResponse
    {
        $user = $this->person($request);
        $data = $this->validateSchedule($request);
        $schedule = DB::transaction(function () use ($user, $data): WorkSchedule {
            $this->assertNotClosed($user, $data['valid_from'], $data['valid_until']);
            $current = WorkSchedule::query()->where('user_id', $user->id)->whereNull('valid_until')->where('valid_from', '<', $data['valid_from'])->first();
            $current?->update(['valid_until' => LocalTime::addDays($data['valid_from'], -1)]);
            $this->assertNoOverlap($user, $data);

            return WorkSchedule::query()->create([...$data, 'user_id' => $user->id]);
        });

        return $this->json(Present::schedule($schedule), 201, $schedule);
    }

    /** Reicht das Modell in einen eingereichten Monat zurück, lässt sich nur noch sein Ende ändern. */
    public function updateSchedule(Request $request, string $id): JsonResponse
    {
        $schedule = WorkSchedule::query()->with('user')->findOrFail($id);
        ETag::requireMatch($request, $schedule);
        $data = $this->validateSchedule($request);
        $schedule->fill($data);
        if (array_diff(array_keys($schedule->getDirty()), ['valid_until']) !== []) {
            $this->assertNotClosed($schedule->user, min((string) $schedule->getOriginal('valid_from'), $data['valid_from']), $schedule->valid_until);
        } elseif ($schedule->isDirty('valid_until')) {
            $from = LocalTime::addDays(min($schedule->getOriginal('valid_until') ?? '9999-12-30', $data['valid_until'] ?? '9999-12-30'), 1);
            $this->assertNotClosed($schedule->user, $from, null);
        }
        $this->assertNoOverlap($schedule->user, $data, $schedule->id);
        $schedule->save();

        return $this->json(Present::schedule($schedule), 200, $schedule);
    }

    public function destroySchedule(Request $request, string $id): JsonResponse
    {
        $schedule = WorkSchedule::query()->with('user')->findOrFail($id);
        ETag::requireMatch($request, $schedule);
        $this->assertNotClosed($schedule->user, $schedule->valid_from, $schedule->valid_until);
        $schedule->delete();

        return $this->noContent();
    }

    /** Ferienguthaben eines Jahres setzen (Anspruch und Übertrag). */
    public function putEntitlement(Request $request): JsonResponse
    {
        $user = $this->person($request);
        $data = $request->validate([
            'year' => ['required', 'integer', 'between:2000,2100'],
            'entitlement_days' => ['required', 'numeric', 'between:0,100', 'multiple_of:0.5'],
            'carried_over_days' => ['required', 'numeric', 'between:-100,100', 'multiple_of:0.5'],
        ]);
        $entitlement = VacationEntitlement::query()->updateOrCreate(
            ['user_id' => $user->id, 'entitlement_year' => (int) $data['year']],
            ['entitlement_tenths' => (int) round($data['entitlement_days'] * 10), 'carried_over_tenths' => (int) round($data['carried_over_days'] * 10)],
        );

        return $this->json(Present::entitlement($entitlement), 200, $entitlement);
    }

    /** Saldovortrag zum Stichtag (TI6) oder Ausgleich, z. B. ausbezahlte Überzeit. */
    public function storeAdjustment(Request $request): JsonResponse
    {
        $user = $this->person($request);
        $data = $request->validate([
            'effective_on' => ['required', 'date_format:Y-m-d'],
            'adjustment_kind' => ['required', Rule::enum(AdjustmentKind::class)],
            'minutes' => ['required', 'integer', 'between:-600000,600000'],
            'reason' => ['required', 'string', 'min:3', 'max:300'],
        ]);
        $this->assertNotClosed($user, $data['effective_on'], null);
        if ($data['adjustment_kind'] === AdjustmentKind::Opening->value && BalanceAdjustment::query()->where('user_id', $user->id)->where('adjustment_kind', AdjustmentKind::Opening)->exists()) {
            throw new ProblemException(409, 'opening_exists', 'Es gibt schon einen Saldovortrag. Bitte zuerst löschen.');
        }
        $adjustment = BalanceAdjustment::query()->create([...$data, 'user_id' => $user->id]);

        return $this->json(Present::adjustment($adjustment), 201, $adjustment);
    }

    /** Saldo und Ferien aller Personen aus einer CSV-Datei (TI6): zuerst Vorschau, dann mit `is_confirmed` speichern. */
    public function importOpenings(Request $request): JsonResponse
    {
        $data = $request->validate(['csv' => ['required', 'string', 'max:200000'], 'is_confirmed' => ['required', 'boolean']]);
        if (! $data['is_confirmed']) {
            return $this->json(['rows' => OpeningImport::preview((string) $data['csv']), 'saved_count' => 0]);
        }

        return $this->json(['rows' => [], 'saved_count' => OpeningImport::save((string) $data['csv'])]);
    }

    public function destroyAdjustment(Request $request, string $id): JsonResponse
    {
        $adjustment = BalanceAdjustment::query()->with('user')->findOrFail($id);
        ETag::requireMatch($request, $adjustment);
        $this->assertNotClosed($adjustment->user, $adjustment->effective_on, null);
        $adjustment->delete();

        return $this->noContent();
    }

    public function storeSupervisor(Request $request): JsonResponse
    {
        $user = $this->person($request);
        $data = $request->validate([
            'supervisor_id' => ['required', 'uuid', Rule::notIn([$user->id])],
            'valid_from' => ['required', 'date_format:Y-m-d'],
            'valid_until' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:valid_from'],
        ], ['supervisor_id.not_in' => 'Niemand ist sich selbst vorgesetzt.']);
        $supervisor = User::query()->inOrganization()->whereNull('disabled_at')->findOrFail((string) $data['supervisor_id']);
        // die Zuordnung gibt Einblick in fremde Zeiten; niemand verschafft ihn sich selbst
        if ($supervisor->id === $this->me()->id) {
            throw new ProblemException(409, 'self_assignment', 'Sich selbst als vorgesetzte Person einzutragen, ist nicht möglich. Bitte eine zweite Person darum bitten.');
        }
        $assignment = SupervisorAssignment::query()->create([...$data, 'user_id' => $user->id]);
        SecurityLog::record('roles.supervisor_assigned', $user->organization_id, ['user_id' => $user->id, 'supervisor_id' => $supervisor->id], null, new Actor('user', $this->me()->id));

        return $this->json(Present::supervisorAssignment($assignment->load('supervisor')), 201, $assignment);
    }

    /** Zuordnung beenden: ab heute nicht mehr gültig, der Eintrag bleibt für die Nachvollziehbarkeit. */
    public function endSupervisor(Request $request, string $id): JsonResponse
    {
        $assignment = SupervisorAssignment::query()->with('supervisor')->findOrFail($id);
        ETag::requireMatch($request, $assignment);
        $yesterday = LocalTime::addDays(LocalTime::today(), -1);
        if ($assignment->valid_from > $yesterday) {
            $assignment->delete();
            // ohne Zeile wäre nicht mehr zu sehen, dass die Person eben noch erhöhte Rechte hatte (Recovery::isPrivileged)
            $assignment->supervisor->update(['access_changed_at' => now(), 'role_changed_at' => now()]);
        } else {
            $assignment->update(['valid_until' => $yesterday]);
        }
        SecurityLog::record('roles.supervisor_ended', $assignment->organization_id, ['user_id' => $assignment->user_id, 'supervisor_id' => $assignment->supervisor_id], null, new Actor('user', $this->me()->id));

        return $this->noContent();
    }

    /** Jahresplan einer Lehrperson je Schuljahr setzen (TIM-F-17). */
    public function putAnnualPlan(Request $request): JsonResponse
    {
        $user = $this->person($request);
        $data = $request->validate([
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['required', 'date_format:Y-m-d', 'after:starts_on'],
            ...array_fill_keys(['teaching_minutes', 'school_minutes', 'collaboration_minutes', 'training_minutes'], ['required', 'integer', 'between:0,200000']),
            'carried_minutes' => ['required', 'integer', 'between:'.config('time.annual.carry_min_minutes').','.config('time.annual.carry_max_minutes')],
        ], ['carried_minutes.between' => 'Der Übertrag beträgt höchstens +'.config('time.annual.carry_max_minutes') / 60 .' und mindestens '.config('time.annual.carry_min_minutes') / 60 .' Stunden.']);
        $overlap = AnnualPlan::query()->where('user_id', $user->id)->where('starts_on', '<>', $data['starts_on'])->where('starts_on', '<=', $data['ends_on'])->where('ends_on', '>=', $data['starts_on'])->exists();
        if ($overlap) {
            throw new ProblemException(409, 'plan_overlap', 'Für diesen Zeitraum besteht schon ein Jahresplan.');
        }
        $plan = AnnualPlan::query()->updateOrCreate(['user_id' => $user->id, 'starts_on' => $data['starts_on']], collect($data)->except('starts_on')->all());

        return $this->json(Present::annualPlan($plan), 200, $plan);
    }

    /** Monatssummen aller Personen eines Monats, ohne einzelne Tage (TIM-F-15). */
    public function monthClosings(Request $request): JsonResponse
    {
        $data = $request->validate(['month' => ['required', 'date_format:Y-m']]);
        $query = MonthClosing::query()->with('user')->where('month_on', $data['month'].'-01');

        return $this->json(CursorPagination::paginate($query, $request, ['submitted_at'], '-submitted_at', fn (MonthClosing $closing): array => [...Present::closingTotals($closing), 'user' => ['id' => $closing->user_id, 'name' => $closing->user->name]]));
    }

    private function person(Request $request): User
    {
        $data = $request->validate(['user_id' => ['required', 'uuid']]);

        return User::query()->inOrganization()->findOrFail((string) $data['user_id']);
    }

    /** @return array{valid_from: string, valid_until: string|null, employment_group: string, workload_basis_points: int, job_title: string|null, workdays: list<int>, daily_target_minutes: int|null, is_off_in_school_holidays: bool, source: string, staffing_release_id: string|null} */
    private function validateSchedule(Request $request): array
    {
        $data = $request->validate([
            'valid_from' => ['required', 'date_format:Y-m-d'],
            'valid_until' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:valid_from'],
            'employment_group' => ['required', Rule::enum(EmploymentGroup::class)],
            'workload_percent' => ['required', 'numeric', 'between:0.01,100'],
            'job_title' => ['nullable', 'string', 'max:80'],
            'workdays' => ['present', 'array', 'max:7'],
            'workdays.*' => ['integer', 'between:1,7', 'distinct'],
            'daily_target_minutes' => ['nullable', 'integer', 'between:0,1440'],
            'is_off_in_school_holidays' => ['required', 'boolean'],
            'staffing_release_id' => ['nullable', 'uuid'],
        ]);
        $workdays = array_map(intval(...), array_values($data['workdays']));
        sort($workdays);

        return [
            'valid_from' => $data['valid_from'],
            'valid_until' => $data['valid_until'] ?? null,
            'employment_group' => $data['employment_group'],
            'workload_basis_points' => (int) round($data['workload_percent'] * 100),
            'job_title' => $data['job_title'] ?? null,
            'workdays' => $workdays,
            'daily_target_minutes' => isset($data['daily_target_minutes']) ? (int) $data['daily_target_minutes'] : null,
            'is_off_in_school_holidays' => (bool) $data['is_off_in_school_holidays'],
            'source' => (isset($data['staffing_release_id']) ? ScheduleSource::Staffing : ScheduleSource::Manual)->value,
            'staffing_release_id' => $data['staffing_release_id'] ?? null,
        ];
    }

    private function assertNotClosed(User $user, string $from, ?string $until): void
    {
        MonthLock::assertOpen($user->id, $from, $until ?? '9999-12-31');
    }

    /** @param  array{valid_from: string, valid_until: string|null}  $data */
    private function assertNoOverlap(User $user, array $data, ?string $except = null): void
    {
        $overlap = WorkSchedule::query()->where('user_id', $user->id)->when($except, fn ($q, $id) => $q->whereKeyNot($id))
            ->where('valid_from', '<=', $data['valid_until'] ?? '9999-12-31')
            ->where(fn ($q) => $q->whereNull('valid_until')->orWhere('valid_until', '>=', $data['valid_from']))->exists();
        if ($overlap) {
            throw new ProblemException(409, 'schedule_overlap', 'In diesem Zeitraum besteht schon ein Arbeitsmodell.');
        }
    }
}
