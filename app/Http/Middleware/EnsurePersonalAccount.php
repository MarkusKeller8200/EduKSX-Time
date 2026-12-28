<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Nur Konten von Personen: Ein Notfallkonto hat keine Zeiten, keine Geräte und keine Seite «Konto». Geändert wird es allein mit
 * `eduksx:notfallkonto` auf dem Server (KONZEPT-ANMELDUNG NK4).
 */
final class EnsurePersonalAccount
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user instanceof User && $user->isEmergency()) {
            throw new AuthorizationException('Für ein Notfallkonto geht das nicht.');
        }

        return $next($request);
    }
}
