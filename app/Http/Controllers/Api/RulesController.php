<?php

namespace App\Http\Controllers\Api;

use App\Enums\CalendarDayKind;
use App\Enums\MonthStatus;
use App\Http\Controllers\Controller;
use App\Http\Present;
use App\Models\Absence;
use App\Models\AbsenceType;
use App\Models\BookingType;
use App\Models\CalendarDay;
use App\Models\MonthClosing;
use App\Models\WorkingTimeRule;
use App\Time\LocalTime;
use App\Time\PublicHolidays;
use EduKSX\Core\Http\CursorPagination;
use EduKSX\Core\Http\ETag;
use EduKSX\Core\Problem\ProblemException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Regeln der Organisation: Arbeitszeitregel, Buchungs- und Abwesenheitsarten, Kalender. Änderungen wirken nie auf
 * Monate, die schon eingereicht oder visiert sind.
 */
class RulesController extends Controller
{
    public function rules(Request $request): JsonResponse
    {
        return $this->json(CursorPagination::paginate(WorkingTimeRule::query(), $request, ['valid_from'], '-valid_from', Present::rule(...)));
    }

    public function storeRule(Request $request): JsonResponse
    {
        $data = $this->validateRule($request);
        $this->assertNotClosed($data['valid_from']);
        $rule = WorkingTimeRule::query()->create($data);

        return $this->json(Present::rule($rule), 201, $rule);
    }

    public function updateRule(Request $request, string $id): JsonResponse
    {
        $rule = WorkingTimeRule::query()->findOrFail($id);
        ETag::requireMatch($request, $rule);
        $data = $this->validateRule($request, $rule);
        $this->assertNotClosed(min($rule->valid_from, $data['valid_from']));
        $rule->update($data);

        return $this->json(Present::rule($rule), 200, $rule);
    }

    public function destroyRule(Request $request, string $id): JsonResponse
    {
        $rule = WorkingTimeRule::query()->findOrFail($id);
        ETag::requireMatch($request, $rule);
        $this->assertNotClosed($rule->valid_from);
        if (WorkingTimeRule::query()->count() === 1) {
            throw new ProblemException(409, 'last_rule', 'Die letzte Regel lässt sich nicht löschen.');
        }
        $rule->delete();

        return $this->noContent();
    }

    public function bookingTypes(Request $request): JsonResponse
    {
        return $this->json(CursorPagination::paginate(BookingType::query(), $request, ['sort_order', 'name'], 'sort_order', Present::bookingType(...)));
    }

    public function storeBookingType(Request $request): JsonResponse
    {
        $data = $this->validateBookingType($request);
        $type = BookingType::query()->create([...$data, 'type_key' => $this->key($data['name'], BookingType::query()->pluck('type_key')->all())]);

        return $this->json(Present::bookingType($type), 201, $type);
    }

    public function updateBookingType(Request $request, string $id): JsonResponse
    {
        $type = BookingType::query()->findOrFail($id);
        ETag::requireMatch($request, $type);
        $data = $this->validateBookingType($request);
        if (! $data['is_active'] && ! BookingType::query()->where('is_active', true)->whereKeyNot($type->id)->exists()) {
            throw new ProblemException(409, 'last_booking_type', 'Mindestens eine Buchungsart muss aktiv bleiben.');
        }
        $type->update($data);

        return $this->json(Present::bookingType($type), 200, $type);
    }

    public function absenceTypes(Request $request): JsonResponse
    {
        return $this->json(CursorPagination::paginate(AbsenceType::query(), $request, ['sort_order', 'name'], 'sort_order', Present::absenceType(...)));
    }

    public function storeAbsenceType(Request $request): JsonResponse
    {
        $data = $this->validateAbsenceType($request);
        $type = AbsenceType::query()->create([...$data, 'type_key' => $this->key($data['name'], AbsenceType::query()->pluck('type_key')->all())]);

        return $this->json(Present::absenceType($type), 201, $type);
    }

    /** Wirkung (Soll, Ferien) bleibt fest, sobald die Art verwendet ist: sonst änderten sich vergangene Monate. */
    public function updateAbsenceType(Request $request, string $id): JsonResponse
    {
        $type = AbsenceType::query()->findOrFail($id);
        ETag::requireMatch($request, $type);
        $data = $this->validateAbsenceType($request);
        $changesEffect = $data['counts_as_target'] !== $type->counts_as_target || $data['reduces_vacation'] !== $type->reduces_vacation;
        if ($changesEffect && Absence::query()->where('absence_type_id', $type->id)->exists()) {
            throw new ProblemException(409, 'type_in_use', 'Die Art ist schon verwendet. Bitte deaktivieren und eine neue anlegen.');
        }
        $type->update($data);

        return $this->json(Present::absenceType($type), 200, $type);
    }

    public function calendar(Request $request): JsonResponse
    {
        $data = $request->validate(['year' => ['nullable', 'integer', 'between:2000,2100']]);
        $query = CalendarDay::query()->when($data['year'] ?? null, fn ($q, $year) => $q->where('starts_on', '<=', "{$year}-12-31")->where('ends_on', '>=', "{$year}-01-01"));

        return $this->json(CursorPagination::paginate($query, $request, ['starts_on'], 'starts_on', Present::calendarDay(...)));
    }

    public function storeCalendarDay(Request $request): JsonResponse
    {
        $data = $this->validateCalendarDay($request);
        $this->assertNotClosed($data['starts_on'], $data['ends_on']);
        $day = CalendarDay::query()->create($data);

        return $this->json(Present::calendarDay($day), 201, $day);
    }

    public function updateCalendarDay(Request $request, string $id): JsonResponse
    {
        $day = CalendarDay::query()->findOrFail($id);
        ETag::requireMatch($request, $day);
        $data = $this->validateCalendarDay($request, $day);
        $this->assertNotClosed(min($day->starts_on, $data['starts_on']), max($day->ends_on, $data['ends_on']));
        $day->update($data);

        return $this->json(Present::calendarDay($day), 200, $day);
    }

    public function destroyCalendarDay(Request $request, string $id): JsonResponse
    {
        $day = CalendarDay::query()->findOrFail($id);
        ETag::requireMatch($request, $day);
        $this->assertNotClosed($day->starts_on, $day->ends_on);
        $day->delete();

        return $this->noContent();
    }

    /** Feiertage des Kantons Zürich für ein Jahr vorschlagen; bestehende Einträge bleiben. */
    public function importHolidays(Request $request): JsonResponse
    {
        $data = $request->validate(['year' => ['required', 'integer', 'between:2020,2100']]);
        $this->assertNotClosed($data['year'].'-01-01', $data['year'].'-12-31');

        return $this->json(['created' => PublicHolidays::store((int) $data['year'])], 201);
    }

    /** @return array{valid_from: string, daily_target_minutes: int, break_steps: list<array{after_minutes: int, break_minutes: int}>, undo_seconds: int, max_backdate_days: int} */
    private function validateRule(Request $request, ?WorkingTimeRule $rule = null): array
    {
        $data = $request->validate([
            'valid_from' => ['required', 'date_format:Y-m-d', Rule::unique('working_time_rules', 'valid_from')->where('organization_id', $this->me()->organization_id)->ignore($rule?->id)],
            'daily_target_minutes' => ['required', 'integer', 'between:60,720'],
            'break_steps' => ['present', 'array', 'max:5'],
            'break_steps.*.after_minutes' => ['required', 'integer', 'between:1,1440', 'distinct'],
            'break_steps.*.break_minutes' => ['required', 'integer', 'between:1,240'],
            'undo_seconds' => ['required', 'integer', 'between:0,3600'],
            'max_backdate_days' => ['required', 'integer', 'between:0,62'],
        ]);
        $steps = array_map(fn (array $step): array => ['after_minutes' => (int) $step['after_minutes'], 'break_minutes' => (int) $step['break_minutes']], array_values($data['break_steps']));
        usort($steps, fn (array $a, array $b): int => $a['after_minutes'] <=> $b['after_minutes']);

        return ['valid_from' => $data['valid_from'], 'daily_target_minutes' => (int) $data['daily_target_minutes'], 'break_steps' => $steps, 'undo_seconds' => (int) $data['undo_seconds'], 'max_backdate_days' => (int) $data['max_backdate_days']];
    }

    /** @return array{name: string, symbol: string, sort_order: int, is_active: bool} */
    private function validateBookingType(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60'],
            'symbol' => ['required', Rule::in(['work', 'home', 'external', 'training'])],
            'sort_order' => ['required', 'integer', 'between:0,999'],
            'is_active' => ['required', 'boolean'],
        ]);

        return ['name' => $data['name'], 'symbol' => $data['symbol'], 'sort_order' => (int) $data['sort_order'], 'is_active' => (bool) $data['is_active']];
    }

    /** @return array<string, mixed> */
    private function validateAbsenceType(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60'],
            'sort_order' => ['required', 'integer', 'between:0,999'],
            ...array_fill_keys(['counts_as_target', 'reduces_vacation', 'needs_approval', 'is_sensitive', 'is_active'], ['required', 'boolean']),
        ]);

        return ['name' => $data['name'], 'sort_order' => (int) $data['sort_order'], ...array_map(boolval(...), array_diff_key($data, ['name' => true, 'sort_order' => true]))];
    }

    /** @return array{starts_on: string, ends_on: string, name: string, kind: string, target_percent: int} */
    private function validateCalendarDay(Request $request, ?CalendarDay $day = null): array
    {
        $data = $request->validate([
            'starts_on' => ['required', 'date_format:Y-m-d', Rule::unique('calendar_days', 'starts_on')->where('organization_id', $this->me()->organization_id)->where('kind', (string) $request->input('kind'))->ignore($day?->id)],
            'ends_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'name' => ['required', 'string', 'max:80'],
            'kind' => ['required', Rule::enum(CalendarDayKind::class)],
            'target_percent' => ['required', 'integer', 'between:0,100'],
        ]);
        if (LocalTime::daysBetween($data['starts_on'], $data['ends_on']) > 92) {
            throw ProblemException::common(422, 'validation_failed', 'Ein Eintrag dauert höchstens drei Monate.', [], ['ends_on' => ['Höchstens drei Monate.']]);
        }

        return ['starts_on' => $data['starts_on'], 'ends_on' => $data['ends_on'], 'name' => $data['name'], 'kind' => $data['kind'], 'target_percent' => (int) $data['target_percent']];
    }

    private function assertNotClosed(string $from, ?string $until = null): void
    {
        $isClosed = MonthClosing::query()->whereIn('status', [MonthStatus::Submitted, MonthStatus::Approved])->where('month_on', '>=', LocalTime::monthStart($from))
            ->when($until, fn ($query, $date) => $query->where('month_on', '<=', $date))->exists();
        if ($isClosed) {
            throw new ProblemException(409, 'month_locked', 'In diesem Zeitraum sind schon Monate eingereicht. Bitte ein späteres Datum wählen.');
        }
    }

    /** @param  array<int, string>  $taken */
    private function key(string $name, array $taken): string
    {
        $base = substr(Str::slug($name, '_', 'de') ?: 'art', 0, 34);
        $key = $base;
        for ($i = 2; in_array($key, $taken, true); $i++) {
            $key = "{$base}_{$i}";
        }

        return $key;
    }
}
