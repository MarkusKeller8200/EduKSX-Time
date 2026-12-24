<!DOCTYPE html>
{{-- Hülle der Stempel-App: liegt auf dem Gerät (resources/js/service-worker.js), darum ohne Namen, ohne Buchungen --}}
<html lang="de-CH">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
        <meta name="description" content="Arbeitszeit mit einem Tipp stempeln, auch ohne Verbindung.">
        <meta name="robots" content="noindex">
        @include('partials.app-head')
        @viteReactRefresh
        @vite(['resources/css/app.css', 'resources/js/stempeln.tsx'])
        <title>Stempeln – EduKSX-Time</title>
    </head>
    <body class="bg-background font-sans text-foreground antialiased">
        <div id="stempeln" data-version="{{ $version['version'] }}" data-stage="{{ $version['stage'] }}" data-build="{{ $version['build'] ?? '' }}"></div>
        <noscript>EduKSX-Time braucht JavaScript zum Stempeln.</noscript>
    </body>
</html>
