<?php

namespace App\Http\Pages;

use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/** Verständliche Fehlerseite statt der Vorgabe des Frameworks; Fehler der API bleiben problem+json. */
final class ErrorPage
{
    public static function respond(Response $response, Throwable $e, Request $request): Response
    {
        $status = $response->getStatusCode();
        if ($request->is('api/*') || ($request->expectsJson() && ! $request->header('X-Inertia'))) {
            return $response;
        }
        if ($status === 419) {
            return back()->with('status', 'Die Seite war zu lange offen. Bitte nochmals versuchen.');
        }
        if (! in_array($status, [403, 404, 429, 503], true) && ! ($status === 500 && ! config('app.debug'))) {
            return $response;
        }

        if ($request->route() === null) {
            Inertia::share(app(HandleInertiaRequests::class)->share($request));   // unbekannte Adresse: keine Middleware gelaufen
        }

        return Inertia::render('fehler', ['status' => $status])->toResponse($request)->setStatusCode($status);
    }
}
