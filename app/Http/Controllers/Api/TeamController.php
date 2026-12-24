<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Present;
use App\Models\Absence;
use App\Models\BookingCorrection;
use App\Models\MonthClosing;
use App\Time\AbsenceService;
use App\Time\CorrectionService;
use App\Time\MonthClosingService;
use App\Time\Team;
use EduKSX\Core\Http\CursorPagination;
use EduKSX\Core\Http\ETag;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Entscheide der vorgesetzten Person im eigenen Team (TIM-F-14, TIM-F-16); fremde Teams ergeben 404. */
class TeamController extends Controller
{
    public function monthClosings(Request $request): JsonResponse
    {
        $data = $request->validate(['status' => ['nullable', Rule::in(['submitted', 'approved', 'returned'])], 'month' => ['nullable', 'date_format:Y-m']]);
        $query = Team::closings($this->me(), MonthClosing::query()->with('user'))
            ->when($data['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->when($data['month'] ?? null, fn ($q, $month) => $q->where('month_on', $month.'-01'));

        return $this->json(CursorPagination::paginate($query, $request, ['month_on'], '-month_on', fn (MonthClosing $closing): array => [...Present::closing($closing), 'user' => ['id' => $closing->user_id, 'name' => $closing->user->name]]));
    }

    public function approveMonth(Request $request, string $id, MonthClosingService $service): JsonResponse
    {
        $closing = Team::closings($this->me(), MonthClosing::query())->findOrFail($id);
        ETag::requireMatch($request, $closing);
        $service->approve($closing, $this->me());

        return $this->json(Present::closing($closing), 200, $closing);
    }

    public function returnMonth(Request $request, string $id, MonthClosingService $service): JsonResponse
    {
        $data = $request->validate(['note' => ['required', 'string', 'min:3', 'max:500']]);
        $closing = Team::closings($this->me(), MonthClosing::query())->findOrFail($id);
        ETag::requireMatch($request, $closing);
        $service->return($closing, $this->me(), $data['note']);

        return $this->json(Present::closing($closing), 200, $closing);
    }

    public function decideAbsence(Request $request, string $id, AbsenceService $service): JsonResponse
    {
        [$approve, $note] = $this->decision($request);
        $absence = $this->inTeam(Absence::query()->with('absenceType'))->findOrFail($id);
        ETag::requireMatch($request, $absence);
        $service->decide($absence, $this->me(), $approve, $note);

        return $this->json(Present::absence($absence), 200, $absence);
    }

    public function decideCorrection(Request $request, string $id, CorrectionService $service): JsonResponse
    {
        [$approve, $note] = $this->decision($request);
        $correction = $this->inTeam(BookingCorrection::query())->findOrFail($id);
        ETag::requireMatch($request, $correction);
        $service->decide($correction, $this->me(), $approve, $note);

        return $this->json(Present::correction($correction), 200, $correction);
    }

    /** @return array{0: bool, 1: string|null} */
    private function decision(Request $request): array
    {
        $data = $request->validate(['approve' => ['required', 'boolean'], 'note' => ['nullable', 'string', 'max:500', Rule::requiredIf(! $request->boolean('approve'))]]);

        return [(bool) $data['approve'], $data['note'] ?? null];
    }

    /**
     * @template T of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<T>  $query
     * @return Builder<T>
     */
    private function inTeam(Builder $query): Builder
    {
        return $query->whereIn('user_id', Team::memberIds($this->me()));
    }
}
