<?php

namespace App\Http\Controllers\Api;

use App\Auth\AddressChange;
use App\Auth\DeviceSessions;
use App\Auth\PasskeyDuty;
use App\Auth\SecondFactor;
use App\Data\PersonalExport;
use App\Enums\AnnualCategory;
use App\Enums\BookingKind;
use App\Enums\HalfDay;
use App\Http\Controllers\Controller;
use App\Http\Present;
use App\Models\Absence;
use App\Models\AbsenceType;
use App\Models\AnnualPlan;
use App\Models\AnnualWorkEntry;
use App\Models\Booking;
use App\Models\BookingCorrection;
use App\Models\BookingType;
use App\Models\DeviceSession;
use App\Time\AbsenceService;
use App\Time\AnnualAccount;
use App\Time\CorrectionService;
use App\Time\History;
use App\Time\LocalTime;
use App\Time\MonthClosingService;
use App\Time\TimeAccount;
use Carbon\CarbonImmutable;
use EduKSX\Core\Http\CursorPagination;
use EduKSX\Core\Problem\ProblemException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Eigene Zeiten, Anträge, Monate und Geräte (`/api/v1/me/…`); verlangt eine normale Anmeldung. */
class MeController extends Controller
{
    public function bookings(Request $request): JsonResponse
    {
        $data = $request->validate(['from' => ['nullable', 'date_format:Y-m-d'], 'until' => ['nullable', 'date_format:Y-m-d']]);
        $query = Booking::query()->where('user_id', $this->me()->id)
            ->when($data['from'] ?? null, fn ($q, $from) => $q->where('work_on', '>=', $from))
            ->when($data['until'] ?? null, fn ($q, $until) => $q->where('work_on', '<=', $until));

        return $this->json(CursorPagination::paginate($query, $request, ['booked_at'], '-booked_at', Present::booking(...)));
    }

    public function history(): JsonResponse
    {
        return $this->json(History::for($this->me()));
    }

    public function absences(Request $request): JsonResponse
    {
        $query = Absence::query()->with('absenceType')->where('user_id', $this->me()->id);

        return $this->json(CursorPagination::paginate($query, $request, ['valid_from'], '-valid_from', Present::absence(...)));
    }

    public function storeAbsence(Request $request, AbsenceService $service): JsonResponse
    {
        $data = $request->validate([
            'absence_type_id' => ['required', 'uuid'],
            'valid_from' => ['required', 'date_format:Y-m-d'],
            'valid_until' => ['required', 'date_format:Y-m-d', 'after_or_equal:valid_from'],
            'half_day' => ['nullable', Rule::enum(HalfDay::class), Rule::prohibitedIf($request->input('valid_from') !== $request->input('valid_until'))],
            'remark' => ['nullable', 'string', 'max:300'],
        ]);
        if (LocalTime::daysBetween($data['valid_from'], $data['valid_until']) > 366) {
            throw ProblemException::common(422, 'validation_failed', 'Eine Abwesenheit dauert höchstens ein Jahr.', [], ['valid_until' => ['Höchstens ein Jahr.']]);
        }
        $type = AbsenceType::query()->where('is_active', true)->findOrFail((string) $data['absence_type_id']);
        $absence = $service->request($this->me(), $type, $data['valid_from'], $data['valid_until'], HalfDay::tryFrom((string) ($data['half_day'] ?? '')), $data['remark'] ?? null);

        return $this->json(Present::absence($absence), 201, $absence);
    }

    public function withdrawAbsence(string $id, AbsenceService $service): JsonResponse
    {
        $service->withdraw(Absence::query()->where('user_id', $this->me()->id)->findOrFail($id));

        return $this->noContent();
    }

    public function corrections(Request $request): JsonResponse
    {
        $query = BookingCorrection::query()->where('user_id', $this->me()->id);

        return $this->json(CursorPagination::paginate($query, $request, ['work_on'], '-work_on', Present::correction(...)));
    }

    public function storeCorrection(Request $request, CorrectionService $service): JsonResponse
    {
        $data = $request->validate([
            'work_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.LocalTime::today()],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
            'proposed_bookings' => ['present', 'array', 'max:40'],
            'proposed_bookings.*.booking_kind' => ['required', Rule::enum(BookingKind::class)],
            'proposed_bookings.*.booked_at' => ['required', 'date'],
            'proposed_bookings.*.booking_type_id' => ['required', 'uuid', Rule::in(BookingType::query()->pluck('id')->all())],
        ]);
        $proposed = array_map(fn (array $entry): array => [
            'booking_kind' => (string) $entry['booking_kind'],
            'booked_at' => (string) Present::instant(CarbonImmutable::parse($entry['booked_at'], 'UTC')),
            'booking_type_id' => (string) $entry['booking_type_id'],
        ], array_values($data['proposed_bookings']));
        $correction = $service->request($this->me(), $data['work_on'], $proposed, $data['reason']);

        return $this->json(Present::correction($correction), 201, $correction);
    }

    public function withdrawCorrection(string $id, CorrectionService $service): JsonResponse
    {
        $service->withdraw(BookingCorrection::query()->where('user_id', $this->me()->id)->findOrFail($id));

        return $this->noContent();
    }

    public function month(string $month): JsonResponse
    {
        return $this->json(Present::month((new TimeAccount($this->me()))->month($month.'-01')));
    }

    public function submitMonth(string $month, MonthClosingService $service): JsonResponse
    {
        $closing = $service->submit($this->me(), $month.'-01');

        return $this->json(Present::closing($closing), 201, $closing);
    }

    public function annual(string $id): JsonResponse
    {
        return $this->json(Present::annualSummary(AnnualAccount::summary(AnnualPlan::query()->where('user_id', $this->me()->id)->findOrFail($id))));
    }

    public function annualEntries(Request $request): JsonResponse
    {
        $query = AnnualWorkEntry::query()->where('user_id', $this->me()->id);

        return $this->json(CursorPagination::paginate($query, $request, ['worked_on'], '-worked_on', Present::annualEntry(...)));
    }

    public function storeAnnualEntry(Request $request): JsonResponse
    {
        $data = $request->validate([
            'worked_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.LocalTime::today()],
            'category' => ['required', Rule::enum(AnnualCategory::class)],
            'minutes' => ['required', 'integer', 'min:1', 'max:6000'],
            'remark' => ['nullable', 'string', 'max:120'],
        ]);
        $isPlanned = AnnualPlan::query()->where('user_id', $this->me()->id)->where('starts_on', '<=', $data['worked_on'])->where('ends_on', '>=', $data['worked_on'])->exists();
        if (! $isPlanned) {
            throw new ProblemException(409, 'no_annual_plan', 'Für diesen Tag besteht kein Jahresplan. Bitte an die Schulverwaltung wenden.');
        }
        $entry = AnnualWorkEntry::query()->create([...$data, 'user_id' => $this->me()->id]);

        return $this->json(Present::annualEntry($entry), 201, $entry);
    }

    public function destroyAnnualEntry(string $id): JsonResponse
    {
        AnnualWorkEntry::query()->where('user_id', $this->me()->id)->findOrFail($id)->delete();

        return $this->noContent();
    }

    public function devices(): JsonResponse
    {
        $devices = DeviceSession::query()->where('user_id', $this->me()->id)->whereNull('revoked_at')->where('expires_at', '>', now())->orderByDesc('created_at')->get();

        return $this->json(['data' => $devices->map(Present::device(...))->all()]);
    }

    public function revokeDevice(string $id): JsonResponse
    {
        DeviceSessions::revoke(DeviceSession::query()->where('user_id', $this->me()->id)->findOrFail($id), $this->me());

        return $this->noContent();
    }

    /** Eigene Daten herunterladen (Auskunft, IDG § 20). */
    public function export(): JsonResponse
    {
        return $this->json(PersonalExport::for($this->me()))
            ->setEncodingOptions(JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT)
            ->withHeaders(['Content-Disposition' => 'attachment; filename="eduksx-time-meine-daten.json"']);
    }

    /** Eine von der Administration geänderte E-Mail bestätigen (Auflage 55). */
    public function confirmEmail(Request $request): JsonResponse
    {
        AddressChange::confirmOwn($this->me(), (string) $request->validate(['email' => ['required', 'string', 'max:254']])['email']);

        return $this->noContent();
    }

    /** Frische Bestätigung mit dem zweiten Faktor vor heiklen Aktionen (API C1). */
    public function stepUp(Request $request): JsonResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:20']]);
        $user = $this->me();
        $wait = SecondFactor::blockedFor($user);
        if ($wait > 0) {
            throw ProblemException::common(429, 'too_many_requests', "Zu viele Versuche. Bitte in {$wait} Sekunden nochmals.", ['Retry-After' => (string) $wait]);
        }
        if (! SecondFactor::check($user, (string) $data['code'], allowRecovery: ! PasskeyDuty::covers($user))) {
            SecondFactor::failed($user);

            throw ProblemException::common(422, 'validation_failed', 'Der Code stimmt nicht.', [], ['code' => ['Der Code stimmt nicht.']]);
        }
        SecondFactor::clear($user);
        SecondFactor::confirm($request, $user);

        return $this->noContent();
    }
}
