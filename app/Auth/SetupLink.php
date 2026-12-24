<?php

namespace App\Auth;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;

/**
 * Links der Administration, signiert, befristet und an das bisherige Passwort gebunden. Sie werden persönlich
 * übergeben; das Modul versendet keine Mails.
 *
 * - Einrichtungslink: neues Konto oder vergessenes Passwort; nach dem Setzen ungültig.
 * - Link für den zweiten Faktor: wirkt nur zusammen mit dem Passwort der Person (KONZEPT-ANMELDUNG §3c ZF5) und nur,
 *   solange das Konto keinen zweiten Faktor hat.
 */
final class SetupLink
{
    /** Sitzung: Link für den zweiten Faktor geöffnet, das Passwort fehlt noch. */
    private const FACTOR = 'auth.factor_link';

    private const FACTOR_SECONDS = 1800;

    public static function for(User $user): string
    {
        return self::url('password.setup', $user);
    }

    public static function forSecondFactor(User $user): string
    {
        return self::url('two-factor.link', $user);
    }

    public static function account(Request $request, string $id, string $route = 'password.setup'): User
    {
        $user = $request->hasValidSignature() ? User::query()->find($id) : null;
        abort_unless($user !== null && $user->isActive() && hash_equals(self::version($route, $user), (string) $request->query('v')), 403, 'Der Link ist abgelaufen oder wurde schon benutzt.');

        return $user;
    }

    public static function openSecondFactor(Request $request, User $user): void
    {
        $request->session()->put(self::FACTOR, ['id' => $user->id, 'at' => now()->getTimestamp()]);
    }

    /** Wurde in dieser Sitzung der Link für dieses Konto geöffnet? Gilt für eine Anmeldung. */
    public static function takeSecondFactor(Request $request, User $user): bool
    {
        $link = $request->session()->pull(self::FACTOR);

        return is_array($link) && $link['id'] === $user->id && now()->getTimestamp() - $link['at'] <= self::FACTOR_SECONDS;
    }

    private static function url(string $route, User $user): string
    {
        return URL::temporarySignedRoute($route, now()->addHours((int) config('time.accounts.setup_link_hours')), ['user' => $user->id, 'v' => self::version($route, $user)]);
    }

    private static function version(string $route, User $user): string
    {
        // ein späteres Zurücksetzen macht ältere Links für den zweiten Faktor ungültig
        $state = $route === 'two-factor.link' ? '|'.$user->recovery_kind.'|'.$user->recovery_at?->getTimestamp() : '';

        return substr(hash_hmac('sha256', $route.'|'.$user->id.'|'.$user->password.$state, (string) config('app.key')), 0, 32);
    }
}
