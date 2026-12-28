<?php

use App\Http\Middleware\AllowGeolocation;
use App\Http\Middleware\AuthenticateStamping;
use App\Http\Middleware\EnsurePersonalAccount;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\RequireAppRequest;
use App\Http\Middleware\SetOrganization;
use App\Http\Pages\ErrorPage;
use EduKSX\Core\Http\Middleware\SessionTimeout;
use EduKSX\Core\Http\Problem;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        apiPrefix: 'api/v1',
        // Hülle der Stempel-App ohne Sitzung und ohne Personendaten: nur so darf der Service Worker sie aufbewahren
        then: fn () => Route::group([], base_path('routes/app.php')),
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // hinter einem Reverse Proxy: HTTPS und Client-IP aus den Proxy-Kopfzeilen; Schutz-Kopfzeilen setzt eduksx/core
        $middleware->trustProxies(at: '*');

        // ganz aussen, denn eduksx/core sperrt den Standort in jeder Antwort
        $middleware->prepend(AllowGeolocation::class);

        // Das Cookie der Gerätesitzung ist zufällig und serverseitig nur als Hash gespeichert
        $middleware->encryptCookies(except: ['eduksx_time_device']);

        $middleware->web(append: [
            SessionTimeout::class,
            SetOrganization::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);
        // Die API teilt die Sitzung der Oberfläche; Schutz vor fremden Seiten über RequireAppRequest
        $middleware->api(prepend: [
            EncryptCookies::class,
            AddQueuedCookiesToResponse::class,
            StartSession::class,
            SessionTimeout::class,
            SetOrganization::class,
            RequireAppRequest::class,
        ]);
        // Reihenfolge: Mandant und Fehlerseiten stehen bereit, bevor Anmeldung und Rechte geprüft werden
        $middleware->appendToPriorityList(StartSession::class, SessionTimeout::class);
        $middleware->appendToPriorityList(SessionTimeout::class, SetOrganization::class);
        $middleware->appendToPriorityList(SetOrganization::class, RequireAppRequest::class);
        $middleware->appendToPriorityList(RequireAppRequest::class, HandleInertiaRequests::class);
        $middleware->appendToPriorityList(HandleInertiaRequests::class, AuthenticateStamping::class);
        $middleware->alias(['stamping' => AuthenticateStamping::class, 'personal' => EnsurePersonalAccount::class]);

        $middleware->redirectGuestsTo('/anmelden');
        $middleware->redirectUsersTo(fn (Request $request): string => $request->user()?->isEmergency() === true ? '/admin/system' : '/stempeln');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontFlash(['code', 'current_password', 'password', 'password_confirmation']);
        $exceptions->shouldRenderJsonWhen(fn (Request $request): bool => $request->is('api/*') || $request->expectsJson());
        Problem::register($exceptions);
        // Passkey-Routen antworten ausserhalb der API ebenfalls mit JSON
        $exceptions->render(fn (Throwable $e, Request $request) => $request->wantsJson() ? Problem::fromThrowable($e, $request) : null);
        $exceptions->respond(ErrorPage::respond(...));
    })->create();
