<?php

namespace App\Auth;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Sitzungen im Browser beenden; Gerätesitzungen fürs Stempeln siehe DeviceSessions. */
final class Sessions
{
    public static function end(User $user, ?string $except = null): void
    {
        DB::table((string) config('session.table', 'sessions'))->where('user_id', $user->id)->when($except, fn ($query) => $query->where('id', '<>', $except))->delete();
    }

    /** Überall abmelden, auch verbundene Geräte; `$except` ist die Sitzung, die offen bleibt. */
    public static function endEverywhere(User $user, ?User $by, ?string $except = null): void
    {
        self::end($user, $except);
        DeviceSessions::revokeAll($user, $by);
    }
}
