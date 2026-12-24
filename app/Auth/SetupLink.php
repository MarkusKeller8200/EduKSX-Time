<?php

namespace App\Auth;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;

/**
 * Einrichtungslink für ein neues Konto oder ein vergessenes Passwort: signiert, befristet und an das bisherige Passwort
 * gebunden, also nach dem Setzen ungültig. Die Administration übergibt ihn persönlich; das Modul versendet keine Mails.
 */
final class SetupLink
{
    public static function for(User $user): string
    {
        return URL::temporarySignedRoute('password.setup', now()->addHours((int) config('time.accounts.setup_link_hours')), ['user' => $user->id, 'v' => self::version($user)]);
    }

    public static function account(Request $request, string $id): User
    {
        $user = $request->hasValidSignature() ? User::query()->find($id) : null;
        abort_unless($user !== null && $user->isActive() && hash_equals(self::version($user), (string) $request->query('v')), 403, 'Der Link ist abgelaufen oder wurde schon benutzt.');

        return $user;
    }

    private static function version(User $user): string
    {
        return substr(hash_hmac('sha256', $user->id.'|'.$user->password, (string) config('app.key')), 0, 32);
    }
}
