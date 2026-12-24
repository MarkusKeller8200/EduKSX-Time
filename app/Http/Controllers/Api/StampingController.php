<?php

namespace App\Http\Controllers\Api;

use App\Auth\DeviceSessions;
use App\Enums\BookingKind;
use App\Enums\BookingOrigin;
use App\Http\Controllers\Controller;
use App\Http\Present;
use App\Models\Booking;
use App\Support\CurrentUser;
use App\Time\BookingService;
use App\Time\LocalTime;
use App\Time\TimeAccount;
use Carbon\CarbonImmutable;
use EduKSX\Core\Problem\ProblemException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Wege fürs Stempeln: normale Anmeldung oder Gerätesitzung (TI4). Eine Gerätesitzung sieht nur den heutigen Tag und
 * den Tag einer noch offenen Buchung.
 */
class StampingController extends Controller
{
    public function __construct(private readonly BookingService $bookings) {}

    public function status(): JsonResponse
    {
        return $this->json($this->currentStatus());
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([...$this->bookingRules(), 'sent_at' => ['required', 'date']]);
        $result = $this->record($data, $this->clockOffset($data['sent_at']));

        return $this->json(['booking' => Present::booking($result['booking']), 'status' => $this->currentStatus()], $result['created'] ? 201 : 200);
    }

    /**
     * Warteschlange eines Geräts übertragen (TIM-F-07): jede Buchung für sich, in zeitlicher Reihenfolge. Abgelehnte
     * kommen mit Grund zurück, die übrigen gelten trotzdem.
     */
    public function batch(Request $request): JsonResponse
    {
        $limit = (int) config('time.bookings.batch_limit');
        $data = $request->validate([
            'sent_at' => ['required', 'date'],
            'bookings' => ['present', 'array', "max:{$limit}"],
            ...$this->bookingRules('bookings.*.'),
            'bookings.*.cancelled_at' => ['nullable', 'date'],
            'cancellations' => ['present', 'array', "max:{$limit}"],
            'cancellations.*.booking_id' => ['required', 'uuid'],
            'cancellations.*.cancelled_at' => ['required', 'date'],
        ]);
        $offset = $this->clockOffset($data['sent_at']);
        $results = [];
        $entries = collect((array) $data['bookings'])->sortBy(fn (array $entry): int => self::instant($entry['booked_at'])->getTimestamp())->values();
        foreach ($entries as $entry) {
            $results[] = $this->attempt((string) $entry['id'], fn (): string => $this->record($entry, $offset, true)['created'] ? 'created' : 'duplicate');
        }
        $cancellations = [];
        foreach ($data['cancellations'] as $entry) {
            $cancellations[] = $this->attempt((string) $entry['booking_id'], function () use ($entry): string {
                $this->bookings->undo($this->me(), (string) $entry['booking_id'], self::instant($entry['cancelled_at']));

                return 'cancelled';
            });
        }

        return $this->json(['bookings' => $results, 'cancellations' => $cancellations, 'status' => $this->currentStatus()]);
    }

    public function cancel(string $id): JsonResponse
    {
        $booking = $this->bookings->undo($this->me(), $this->uuid($id));

        return $this->json(['booking' => Present::booking($booking), 'status' => $this->currentStatus()]);
    }

    public function backdate(Request $request): JsonResponse
    {
        $data = $request->validate(['id' => ['required', 'uuid'], 'booked_at' => ['required', 'date']]);
        $result = $this->bookings->backdateClockOut($this->me(), (string) $data['id'], self::instant($data['booked_at']), CurrentUser::deviceSession());

        return $this->json(['booking' => Present::booking($result['booking']), 'status' => $this->currentStatus()], $result['created'] ? 201 : 200);
    }

    public function day(string $date): JsonResponse
    {
        abort_unless(LocalTime::isDate($date), 404);
        $user = $this->me();
        $isViaDevice = CurrentUser::deviceSession() !== null;
        if ($isViaDevice && $date !== LocalTime::today()) {
            $last = $this->bookings->last($user);
            if ($last === null || $last->booking_kind === BookingKind::ClockOut || $date !== $last->work_on) {
                throw new ProblemException(403, 'login_required', 'Frühere Tage zeigt EduKSX-Time nur nach einer normalen Anmeldung.');
            }
        }
        $day = Present::day((new TimeAccount($user))->day($date));

        return $this->json($isViaDevice ? [...$day, 'absences' => []] : $day);
    }

    /** @return array<string, list<mixed>> */
    private function bookingRules(string $prefix = ''): array
    {
        return [
            $prefix.'id' => ['required', 'uuid'],
            $prefix.'booking_kind' => ['required', Rule::enum(BookingKind::class)],
            $prefix.'booked_at' => ['required', 'date'],
            $prefix.'booking_type_id' => ['nullable', 'uuid'],
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{booking: Booking, created: bool}
     */
    private function record(array $data, int $offset, bool $isOffline = false): array
    {
        $device = CurrentUser::deviceSession();
        $undoneAt = $data['cancelled_at'] ?? null;

        return $this->bookings->record(
            $this->me(),
            strtolower((string) $data['id']),
            BookingKind::from((string) $data['booking_kind']),
            self::instant($data['booked_at']),
            isset($data['booking_type_id']) ? (string) $data['booking_type_id'] : null,
            $device !== null ? BookingOrigin::App : BookingOrigin::Web,
            $device,
            $isOffline,
            $offset,
            $undoneAt !== null ? self::instant($undoneAt) : null,
        );
    }

    /**
     * @param  \Closure(): string  $action
     * @return array{id: string, result: string, code?: string, detail?: string}
     */
    private function attempt(string $id, \Closure $action): array
    {
        try {
            return ['id' => $id, 'result' => $action()];
        } catch (ProblemException $e) {
            return ['id' => $id, 'result' => 'rejected', 'code' => $e->problemCode, 'detail' => $e->getMessage()];
        } catch (ModelNotFoundException) {
            return ['id' => $id, 'result' => 'rejected', 'code' => 'not_found', 'detail' => 'Die Buchung gibt es nicht.'];
        }
    }

    /** Serverzeit minus Gerätezeit (TIM-NF-03). */
    private function clockOffset(mixed $sentAt): int
    {
        return $sentAt === null ? 0 : (int) self::instant($sentAt)->diffInSeconds(CarbonImmutable::now());
    }

    private static function instant(mixed $value): CarbonImmutable
    {
        return CarbonImmutable::parse((string) $value, 'UTC')->utc()->startOfSecond();
    }

    private function uuid(string $id): string
    {
        abort_unless(Str::isUuid($id), 404);

        return strtolower($id);
    }

    /** @return array<string, mixed> */
    private function currentStatus(): array
    {
        $user = $this->me();
        $isViaDevice = CurrentUser::deviceSession() !== null;

        return Present::status($user, $isViaDevice, $isViaDevice || (DeviceSessions::resolve(request())['user']->id ?? null) === $user->id);
    }
}
