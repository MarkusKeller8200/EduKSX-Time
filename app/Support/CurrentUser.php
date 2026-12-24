<?php

namespace App\Support;

use App\Models\DeviceSession;
use App\Models\User;
use EduKSX\Core\Data\Actor;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Context;

/**
 * Handelnde Person der Anfrage: aus der normalen Anmeldung oder aus der Gerätesitzung fürs Stempeln (TI4). Die
 * Gerätesitzung meldet niemanden beim Guard an; so öffnet sie nie etwas anderes als die Wege zum Stempeln.
 */
final class CurrentUser
{
    private const DEVICE = 'time_device_session';

    public static function viaDevice(DeviceSession $session, User $user): void
    {
        Context::addHidden(self::DEVICE, ['session' => $session, 'user' => $user]);
    }

    public static function forget(): void
    {
        Context::forgetHidden(self::DEVICE);
    }

    public static function get(): ?User
    {
        $user = Auth::user();

        return $user instanceof User ? $user : (self::device()['user'] ?? null);
    }

    public static function require(): User
    {
        return self::get() ?? abort(401);
    }

    public static function id(): ?string
    {
        return self::get()?->id;
    }

    public static function deviceSession(): ?DeviceSession
    {
        return Auth::check() ? null : (self::device()['session'] ?? null);
    }

    public static function actor(): ?Actor
    {
        $id = self::id();

        return $id !== null ? new Actor('user', $id) : (app()->runningInConsole() ? Actor::console() : null);
    }

    /** @return array{session: DeviceSession, user: User}|null */
    private static function device(): ?array
    {
        /** @var array{session: DeviceSession, user: User}|null $device */
        $device = Context::getHidden(self::DEVICE);

        return $device;
    }
}
