<?php

namespace App\Http\Middleware;

use Closure;
use EduKSX\Core\Problem\ProblemException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Schutz vor Anfragen fremder Seiten (CSRF) für die API mit Cookie: ändernde Anfragen brauchen die Kopfzeile
 * `X-EduKSX-App`. Fremde Seiten können sie nicht ohne CORS-Freigabe setzen, und die gibt es nicht. Anders als ein
 * CSRF-Token funktioniert das auch nach Tagen offline. Zusätzlich muss `Origin`, falls gesendet, zur Anwendung passen.
 */
final class RequireAppRequest
{
    public const HEADER = 'X-EduKSX-App';

    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->isMethodSafe()) {
            $origin = $request->headers->get('Origin');
            if ($request->headers->get(self::HEADER) !== 'time' || ($origin !== null && $origin !== $request->getSchemeAndHttpHost())) {
                throw ProblemException::common(403, 'forbidden', 'Die Anfrage kommt nicht aus der Anwendung.');
            }
        }

        return $next($request);
    }
}
