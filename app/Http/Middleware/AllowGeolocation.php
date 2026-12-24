<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Standort nur auf zwei eigenen Seiten freigeben (TIM-F-19): Stempel-App und Karte der Arbeitsorte. Überall sonst sperrt
 * ihn eduksx/core. Der Browser fragt die Person trotzdem, und die Position bleibt auf dem Gerät (TIM-NF-04).
 */
final class AllowGeolocation
{
    private const ROUTES = ['stamping', 'workplaces'];

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        if ($request->routeIs(...self::ROUTES)) {
            $policy = (string) $response->headers->get('Permissions-Policy');
            $response->headers->set('Permissions-Policy', str_replace('geolocation=()', 'geolocation=(self)', $policy));
        }

        return $response;
    }
}
