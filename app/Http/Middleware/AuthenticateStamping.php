<?php

namespace App\Http\Middleware;

use App\Auth\DeviceSessions;
use App\Models\User;
use App\Support\CurrentUser;
use Closure;
use EduKSX\Core\OrganizationContext;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Zugang zu den Wegen fürs Stempeln: normale Anmeldung oder Gerätesitzung (TI4). Nur diese Middleware nimmt die
 * Gerätesitzung an; alle übrigen Routen verlangen `auth`.
 */
final class AuthenticateStamping
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user instanceof User) {
            if ($user->isEmergency()) {
                throw new AuthorizationException('Für ein Notfallkonto geht das nicht.');
            }

            return $next($request);
        }
        $device = DeviceSessions::resolve($request) ?? throw new AuthenticationException;
        CurrentUser::viaDevice($device['session'], $device['user']);
        OrganizationContext::set($device['user']->organization_id);
        $response = $next($request);
        if ($device['renew']) {
            $response->headers->setCookie(DeviceSessions::cookie((string) $request->cookies->get(DeviceSessions::cookieName()), $device['session']->expires_at));
        }

        return $response;
    }
}
