<?php

namespace App\Auth;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;

/**
 * Links der Administration, signiert, befristet und an das bisherige Passwort sowie den letzten Eingriff in den Zugang
 * gebunden: Jedes Zurücksetzen und jede Sperre macht ältere Links ungültig. Der Einrichtungslink wird persönlich übergeben, der
 * Link für den zweiten Faktor mit Mailserver direkt an die Person geschickt.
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
        $user = $request->hasValidSignature(absolute: false) ? User::query()->find($id) : null;
        abort_unless($user !== null && $user->isActive() && ! $user->isEmergency() && hash_equals(self::version($route, $user), (string) $request->query('v')), 403, 'Der Link ist abgelaufen oder wurde schon benutzt.');

        return $user;
    }

    public static function openSecondFactor(Request $request, User $user): void
    {
        $request->session()->put(self::FACTOR, ['id' => $user->id, 'at' => now()->getTimestamp(), 'version' => Recovery::version($user)]);
    }

    /** Wurde in dieser Sitzung der Link für dieses Konto geöffnet? Gilt für eine Anmeldung. */
    public static function takeSecondFactor(Request $request, User $user): bool
    {
        $link = $request->session()->pull(self::FACTOR);

        return is_array($link) && $link['id'] === $user->id && ($link['version'] ?? null) === Recovery::version($user) && now()->getTimestamp() - $link['at'] <= self::FACTOR_SECONDS;
    }

    private static function url(string $route, User $user): string
    {
        // nie der Host der Anfrage: Er liesse sich mit einer Kopfzeile fälschen, und der Link geht auch per Mail
        return rtrim((string) config('app.url'), '/').URL::temporarySignedRoute($route, now()->addHours((int) config('time.accounts.setup_link_hours')), ['user' => $user->id, 'v' => self::version($route, $user)], absolute: false);
    }

    private static function version(string $route, User $user): string
    {
        return substr(hash_hmac('sha256', implode('|', [$route, $user->id, $user->password, Recovery::version($user)]), (string) config('app.key')), 0, 32);
    }
}
