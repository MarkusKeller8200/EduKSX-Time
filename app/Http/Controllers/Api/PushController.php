<?php

namespace App\Http\Controllers\Api;

use App\Auth\DeviceSessions;
use App\Http\Controllers\Controller;
use App\Models\DeviceSession;
use App\Models\PushSubscription;
use App\Push\PushSender;
use App\Push\VapidKeys;
use EduKSX\Core\Problem\ProblemException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Mittagshinweise bei geschlossener App (TIM-F-18): freiwillig, nur für ein verbundenes Gerät. Ohne Gerätesitzung liefe
 * der Hinweis nach der Abmeldung weiter.
 */
class PushController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $device = $this->device($request);

        return $this->json([
            'public_key' => config('time.push.enabled') ? VapidKeys::read()['publicKey'] ?? null : null,
            'is_active' => $device !== null && PushSubscription::query()->where('device_session_id', $device->id)->exists(),
        ]);
    }

    public function update(Request $request): JsonResponse
    {
        if (! config('time.push.enabled')) {
            throw new ProblemException(409, 'push_disabled', 'Hinweise bei geschlossener App sind auf dieser Installation ausgeschaltet.');
        }
        $data = $request->validate([
            'endpoint' => ['required', 'string', 'max:2000', function (string $attribute, mixed $value, \Closure $fail): void {
                if (! is_string($value) || ! PushSender::isAllowed($value)) {
                    $fail('Dieser Browser nutzt einen Push-Dienst, den EduKSX-Time nicht zulässt.');
                }
            }],
            'public_key' => ['required', 'string', 'regex:/^[A-Za-z0-9_-]{87}$/'],
            'auth_token' => ['required', 'string', 'regex:/^[A-Za-z0-9_-]{22}$/'],
            'lunch_at' => ['required', 'date_format:H:i', 'after_or_equal:11:45', 'before_or_equal:12:30'],
            'lunch_minutes' => ['required', 'integer', 'between:30,60'],
            'has_sound' => ['required', 'boolean'],
        ]);
        $device = $this->device($request) ?? throw new ProblemException(409, 'device_required', 'Hinweise bei geschlossener App brauchen ein verbundenes Gerät.');
        [$hour, $minute] = array_map(intval(...), explode(':', $data['lunch_at']));
        $hash = hash('sha256', $data['endpoint']);
        // derselbe Browser bei einem anderen Gerät bzw. Konto: Die Hinweise gelten nur noch für dieses
        PushSubscription::query()->where('endpoint_hash', $hash)->where('device_session_id', '!=', $device->id)->delete();
        PushSubscription::query()->updateOrCreate(['device_session_id' => $device->id], [
            'user_id' => $device->user_id,
            'endpoint' => $data['endpoint'],
            'endpoint_hash' => $hash,
            'public_key' => $data['public_key'],
            'auth_token' => $data['auth_token'],
            'lunch_minute' => $hour * 60 + $minute,
            'lunch_length_minutes' => (int) $data['lunch_minutes'],
            'has_sound' => (bool) $data['has_sound'],
        ]);

        return $this->noContent();
    }

    public function destroy(Request $request): JsonResponse
    {
        $device = $this->device($request);
        if ($device !== null) {
            PushSubscription::query()->where('device_session_id', $device->id)->delete();
        }

        return $this->noContent();
    }

    /** Gerätesitzung dieses Geräts, auch wenn daneben eine normale Anmeldung besteht; nur vom selben Konto. */
    private function device(Request $request): ?DeviceSession
    {
        $session = DeviceSessions::resolve($request)['session'] ?? null;

        return $session?->user_id === $this->me()->id ? $session : null;
    }
}
