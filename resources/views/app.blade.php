<!DOCTYPE html>
<html lang="de-CH">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="description" content="EduKSX-Time – Zeiterfassung für Schulen.">
        <meta name="robots" content="{{ \EduKSX\Core\Http\SearchIndex::meta(request()) }}">
        <meta name="referrer" content="{{ request()->is('anmelden/passwort/*', 'konto/zweiter-faktor/*', 'konto/passkey-einrichten/*') ? 'no-referrer' : 'strict-origin-when-cross-origin' }}">
        @include('partials.app-head')
        {{-- Laufende Version für den Hinweis «Neue Version verfügbar» --}}
        @php($version = \App\Support\AppVersion::current())
        <meta name="time-version" content="{{ $version['version'] }}" data-stage="{{ $version['stage'] }}" data-build="{{ $version['build'] ?? '' }}">
        @viteReactRefresh
        @vite(['resources/css/app.css', 'resources/js/app.tsx', "resources/js/pages/{$page['component']}.tsx"])
        <x-inertia::head>
            <title>{{ config('app.name') }}</title>
        </x-inertia::head>
    </head>
    <body class="bg-background font-sans text-foreground antialiased">
        <div id="neue-version"></div>
        <x-inertia::app />
    </body>
</html>
