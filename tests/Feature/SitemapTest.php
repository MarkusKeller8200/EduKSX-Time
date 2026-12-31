<?php

namespace Tests\Feature;

use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as Routes;
use Tests\TestCase;

/** Jede Seite steht in der Sitemap (KONZEPT-MODULVORLAGE §4.5) oder hier mit Grund. */
class SitemapTest extends TestCase
{
    /** Adresse → Grund */
    private const EXCEPTIONS = [
        '/' => 'leitet auf /stempeln',
        'anmelden/code' => 'zweiter Schritt der Anmeldung',
        'anmelden/einrichten' => 'Schritt der Anmeldung, sonst über /konto',
        'anmelden/wiederherstellung' => 'einmalige Anzeige nach dem Einrichten',
        'anmelden/passkey-einrichten' => 'Schritt der Anmeldung, sonst über /konto',
        'anmelden/passkey-neu' => 'nach dem Nachweis, höchstens 15 Minuten',
        'anmelden/passkey-codes' => 'einmalige Anzeige nach dem Einrichten',
        'geraete/verbinden' => 'aus der Stempel-App und /konto',
        'sitemap' => 'die Seite selbst',
        'openapi/time-v1.json' => 'Datei, verlinkt unter /entwickler',
        'api/postman.json' => 'Datei, verlinkt unter /entwickler',
        'up' => 'Prüfung für Docker',
    ];

    public function test_jede_seite_steht_in_der_sitemap(): void
    {
        $sources = implode('', array_map(fn (string $file): string => (string) file_get_contents(resource_path("js/{$file}")), ['lib/nav.tsx', 'lib/links.ts', 'pages/info/sitemap.tsx']));
        $missing = collect(Routes::getRoutes()->getRoutes())
            ->filter(fn (Route $route): bool => in_array('GET', $route->methods(), true) && in_array('web', $route->gatherMiddleware(), true))
            ->map(fn (Route $route): string => (string) preg_replace('#/\{[^}]+\?\}$#', '', $route->uri()))
            ->reject(fn (string $uri): bool => str_contains($uri, '{') || str_starts_with($uri, 'api/v1') || isset(self::EXCEPTIONS[$uri]))
            ->reject(fn (string $uri): bool => str_contains($sources, "'/{$uri}'"))
            ->values()->all();

        $this->assertSame([], $missing);
    }
}
