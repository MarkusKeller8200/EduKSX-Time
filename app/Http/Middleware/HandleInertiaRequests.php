<?php

namespace App\Http\Middleware;

use App\Auth\PasskeyDuty;
use App\Models\Absence;
use App\Models\BookingCorrection;
use App\Models\MonthClosing;
use App\Models\Organization;
use App\Models\User;
use App\Support\AppVersion;
use App\Time\Team;
use Closure;
use EduKSX\Core\Access\Abilities;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Middleware;
use Symfony\Component\HttpFoundation\Response;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    /** Seiten mit Anmeldung nie zwischenspeichern, damit «Zurück» nach dem Abmelden nichts zeigt. */
    public function handle(Request $request, Closure $next): Response
    {
        $isSignedIn = $request->user() !== null;
        $response = parent::handle($request, $next);
        // Die Stempel-App ist keine Inertia-Seite: nach der Anmeldung ganz neu laden statt nachladen
        if ($request->hasHeader('X-Inertia') && $response instanceof RedirectResponse && parse_url($response->getTargetUrl(), PHP_URL_PATH) === '/stempeln') {
            $cookies = $response->headers->getCookies();
            $response = Inertia::location($response->getTargetUrl());
            foreach ($cookies as $cookie) {
                $response->headers->setCookie($cookie); // Gerätesitzung (TI4) kommt mit dieser Antwort
            }
        }
        if ($isSignedIn) {
            $response->headers->set('Cache-Control', 'no-store, private');
        }

        return $response;
    }

    /** @return array<string, mixed> */
    public function share(Request $request): array
    {
        $user = $request->user();
        $user = $user instanceof User ? $user : null;

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => $user !== null ? fn (): array => [
                'user' => ['id' => $user->id, 'name' => $user->name],
                'can' => collect(array_keys(Abilities::all()))->mapWithKeys(fn (string $ability): array => [$ability => Gate::forUser($user)->allows($ability)])->all(),
                // welche Bestätigung der Dialog vor heiklen Aktionen anbietet
                'hasPasskey' => $user->hasPasskey(),
                'isPasskeyOnly' => $user->hasPasskey() && ! $user->hasTotp() && PasskeyDuty::covers($user),
            ] : null,
            'flash' => ['status' => $request->hasSession() ? $request->session()->get('status') : null],
            'footer' => fn (): array => $this->footer(),
            'demo' => (bool) config('time.demo'),
            'shell' => $user !== null ? fn (): array => $this->shell($user) : null,
        ];
    }

    /** @return array<string, mixed> */
    private function footer(): array
    {
        $current = AppVersion::current();
        $repository = rtrim((string) config('time.footer.repository'), '/');
        // Quellcode der laufenden Version (AGPL-3.0 §13)
        $ref = AppVersion::build() ?? 'v'.AppVersion::release();
        $issues = trim((string) config('time.footer.issues'));

        return [
            'version' => $current['version'],
            'stage' => $current['stage'],
            'build' => $current['stage'] === 'stabil' ? null : $current['build'],
            'versionHref' => '/versionen',
            'helpHref' => '/hilfe',
            'privacyHref' => '/datenschutz',
            'legalHref' => '/rechtliches',
            'sourceUrl' => $repository.'/tree/'.$ref,
            'issuesUrl' => $issues !== '' ? $issues : null,
            'links' => [
                ['label' => 'Impressum', 'href' => '/impressum'],
                ['label' => 'KI', 'href' => '/ki'],
                ['label' => 'Entwickler', 'href' => '/entwickler'],
                ['label' => 'API', 'href' => '/api/docs'],
                ['label' => 'Daten: nicht freigegeben', 'href' => '/rechtliches#daten'],
                ...self::external('Projektseite', config('time.footer.pages')),
                ...self::external('Ko-fi', config('time.footer.sponsor')),
            ],
        ];
    }

    /** @return list<array{label: string, href: string, external: bool}> */
    private static function external(string $label, mixed $url): array
    {
        return is_string($url) && str_starts_with($url, 'https://') ? [['label' => $label, 'href' => $url, 'external' => true]] : [];
    }

    /** @return array{organization: string, roleLabel: string, openDecisions: int} */
    private function shell(User $user): array
    {
        $isLead = Gate::forUser($user)->allows('team_time.decide');

        return [
            'organization' => (string) Organization::query()->whereKey($user->organization_id)->value('name'),
            'roleLabel' => $user->roleLabel(),
            'openDecisions' => $isLead ? $this->openDecisions($user) : 0,
        ];
    }

    private function openDecisions(User $user): int
    {
        $ids = Team::memberIds($user);

        return Absence::query()->whereIn('user_id', $ids)->where('status', 'requested')->count()
            + BookingCorrection::query()->whereIn('user_id', $ids)->where('status', 'requested')->count()
            + MonthClosing::query()->whereIn('user_id', $ids)->where('status', 'submitted')->count();
    }
}
