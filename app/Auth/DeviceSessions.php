<?php

namespace App\Auth;

use App\Models\DeviceSession;
use App\Models\PushSubscription;
use App\Models\User;
use App\Time\LocalTime;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use EduKSX\Core\Auth\LocalLogin;
use EduKSX\Core\Data\Actor;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Cookie;

/**
 * Gerätesitzung fürs Stempeln (TI4, TIM-P-08): zufälliger Schlüssel im Cookie (HttpOnly, SameSite=Strict), auf dem
 * Server nur der Hash. Sie öffnet nur Stempeln und den heutigen Tag, verlängert sich bei Nutzung und ist je Gerät
 * widerrufbar. Gespeichert werden nur eine zufällige Installations-ID und die selbst gewählte Bezeichnung.
 */
final class DeviceSessions
{
    public static function connect(User $user, string $installationId, string $label): Cookie
    {
        // Ein Browser gehört zu einem Konto: Sonst liefen auf einem geteilten Gerät Sitzung und Hinweise der Person davor weiter
        DeviceSession::query()->where('installation_id', $installationId)->whereNull('revoked_at')->get()
            ->each(fn (DeviceSession $session) => self::revoke($session, $user));
        // zu viele Geräte: die ältesten enden
        $active = DeviceSession::query()->where('user_id', $user->id)->whereNull('revoked_at')->orderByDesc('created_at')->get();
        $keep = (int) config('time.device.max_per_user') - 1;
        foreach ($active->values() as $index => $session) {
            if ($index >= $keep) {
                self::revoke($session, $user);
            }
        }
        $token = Str::random(64);
        $session = DeviceSession::query()->create([
            'user_id' => $user->id,
            'installation_id' => $installationId,
            'label' => $label,
            'token_hash' => hash('sha256', $token),
            'last_used_on' => LocalTime::today(),
            'expires_at' => self::expiry(CarbonImmutable::now()),
        ]);
        LocalLogin::log('device.connected', $user->organization_id, new Actor('user', $user->id), ['device_session_id' => $session->id]);

        return self::cookie($token, $session->expires_at);
    }

    /**
     * Gültige Gerätesitzung der Anfrage mit ihrem Konto.
     *
     * @return array{session: DeviceSession, user: User, renew: bool}|null
     */
    public static function resolve(Request $request): ?array
    {
        $token = $request->cookies->get(self::cookieName());
        if (! is_string($token) || strlen($token) !== 64) {
            return null;
        }
        $session = DeviceSession::query()->withoutGlobalScope('organization')->where('token_hash', hash('sha256', $token))
            ->whereNull('revoked_at')->where('expires_at', '>', CarbonImmutable::now())
            ->where('created_at', '>', CarbonImmutable::now()->subMonthsNoOverflow(self::maxMonths()))->first();
        $user = $session !== null ? User::query()->find($session->user_id) : null;
        if ($session === null || $user === null || ! $user->isActive()) {
            return null;
        }
        $renew = $session->last_used_on !== LocalTime::today();
        if ($renew && PasskeyDuty::isOverdue($user)) {
            return null;   // einmal am Tag geprüft; nicht übertragene Buchungen bleiben auf dem Gerät
        }
        if ($renew) {
            // nur das Datum der Nutzung, höchstens einmal am Tag
            $session->forceFill(['last_used_on' => LocalTime::today(), 'expires_at' => self::expiry($session->created_at)])->saveQuietly();
        }

        return ['session' => $session, 'user' => $user, 'renew' => $renew];
    }

    public static function revoke(DeviceSession $session, ?User $by): void
    {
        if ($session->revoked_at !== null) {
            return;
        }
        $session->update(['revoked_at' => CarbonImmutable::now()]);
        PushSubscription::query()->withoutGlobalScope('organization')->where('device_session_id', $session->id)->delete();
        LocalLogin::log('device.revoked', $session->organization_id, $by !== null ? new Actor('user', $by->id) : Actor::console(), ['device_session_id' => $session->id, 'user_id' => $session->user_id]);
    }

    public static function revokeAll(User $user, ?User $by): void
    {
        DeviceSession::query()->withoutGlobalScope('organization')->where('user_id', $user->id)->whereNull('revoked_at')->get()
            ->each(fn (DeviceSession $session) => self::revoke($session, $by));
    }

    public static function cookie(string $token, CarbonImmutable $expiresAt): Cookie
    {
        return Cookie::create(self::cookieName(), $token, $expiresAt, '/', null, (bool) config('session.secure'), true, false, Cookie::SAMESITE_STRICT);
    }

    public static function forgetCookie(): Cookie
    {
        return Cookie::create(self::cookieName(), '', 1, '/', null, (bool) config('session.secure'), true, false, Cookie::SAMESITE_STRICT);
    }

    public static function cookieName(): string
    {
        return (string) config('time.device.cookie');
    }

    /** 90 Tage ab der letzten Benutzung, höchstens 12 Monate ab dem Verbinden (AN19). */
    private static function expiry(CarbonInterface $connectedAt): CarbonImmutable
    {
        $idle = CarbonImmutable::now()->addDays((int) config('time.device.lifetime_days'));
        $limit = CarbonImmutable::instance($connectedAt)->addMonthsNoOverflow(self::maxMonths());

        return $idle->min($limit);
    }

    private static function maxMonths(): int
    {
        return (int) config('time.device.max_months');
    }
}
