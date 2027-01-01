<?php

/*
| Konfiguration von eduksx/core (Vorlage: vendor/eduksx/core/config/eduksx.php). Core ergänzt nur fehlende Abschnitte
| der obersten Ebene; ein hier genannter Abschnitt ist deshalb vollständig.
*/
return [
    // Modulschlüssel aus dem Modulregister, nie ändern
    'module' => 'time',

    // leer = Datei VERSION
    'version' => env('EDUKSX_VERSION'),

    'manifest' => [
        'name' => 'EduKSX-Time',
        'operation_mode' => 'isolated',
        'standards' => ['db' => '1.6', 'api' => '1.4'],
        'api_versions' => ['v1'],
        'scopes_offered' => [],
        'scopes_required' => [],
        'roles' => [],
        'events_emitted' => ['time.month_closing.changed'],
        'events_consumed' => [],
        // Kategorie der Abwesenheit kann die Gesundheit betreffen: besondere Personendaten
        'classification' => 'confidential',
        'data_license' => null,
        'urls' => [
            'openapi' => '/openapi/time-v1.json',
            'security_contact' => 'https://github.com/MarkusKeller8200/EduKSX-Time/security',
        ],
        'ui' => null,
    ],

    'access' => require __DIR__.'/access/roles.php',

    'health' => [
        'checks' => ['database', 'migrations', 'queue', 'storage'],
        'critical' => ['database', 'migrations'],
    ],

    'routes' => ['manifest' => true, 'health' => true, 'metrics' => true],

    'history' => ['table' => 'data_changes'],

    'problem_base_url' => env('EDUKSX_PROBLEM_BASE_URL', 'https://docs.eduksx.ch/problems'),

    'api_paths' => ['api/*'],

    // Feldnamen, deren Werte in Protokollen immer maskiert werden
    'logging' => [
        'mask_keys' => ['email', 'name', 'label', 'remark', 'reason', 'decision_note', 'note', 'job_title', 'code', 'password', 'token', 'token_hash', 'secret', 'setup_link', 'installation_id'],
        'package' => [
            'public_key' => env('EDUKSX_SUPPORT_PUBLIC_KEY'),
            'sources' => null,
            'directory' => null,
            'max_days' => 31,
            'max_bytes' => 20 * 1024 * 1024,
            'retention_days' => 30,
        ],
    ],

    'security_log' => [
        'table' => 'security_events',
        'retention_days' => 365,
        'retention' => ['roles' => 1825, 'approvals' => 1825, 'sensitive' => 1825, 'emergency' => 1825, 'holds' => 365],
        'categories' => [
            'account.' => 'roles',
            'team.' => 'sensitive',      // Einsicht der vorgesetzten Person in Zeiten eines Teammitglieds
            'export.' => 'sensitive',
        ],
        'end_actions' => [],
        'max_days' => 3650,
        'denied_window_minutes' => 60,
        'allowed_window_minutes' => 60,
    ],

    // Nur Meldungen des Core zu Notfallkonten; ein Versandprotokoll braucht es dafür nicht
    'mail_log' => ['enabled' => false, 'table' => 'mail_log', 'retention_days' => 90, 'namespaces' => [], 'kinds' => []],

    'schedule' => true,

    // Zurücksetzen des zweiten Faktors: Funktionsadresse für die Kontrolle (KONZEPT-ANMELDUNG ZF7) und Seite hinter dem Link
    'account_management' => ['contact' => env('EDUKSX_ACCOUNT_CONTACT'), 'link' => 'konto/zweiter-faktor', 'passkey_link' => 'konto/passkey-einrichten', 'locks_per_day' => 50],

    // Meldung jedes heiklen Befehls auf dem Server (KONZEPT-ROLLEN §8o)
    'commands' => ['contact' => env('EDUKSX_COMMAND_CONTACT')],

    'auth' => [
        'local' => (bool) env('EDUKSX_AUTH_LOCAL', true),
        // kurze Sitzung (30 Minuten Leerlauf) überall, wo fremde Zeiten oder Konten sichtbar sind
        'admin_paths' => ['verwaltung', 'verwaltung/*', 'admin', 'admin/*', 'team', 'team/*', 'api/v1/org/*'],
        'login_path' => '/anmelden',
        'password_blocklist' => env('EDUKSX_PASSWORD_BLOCKLIST'),
        'step_up_minutes' => 10,
        // Kontosperre: nach so vielen Fehlversuchen im Fenster (Minuten) so lange (Minuten) kein Passwort; Passkeys bleiben offen
        'lock' => ['failures' => 10, 'window' => 15, 'minutes' => 15],
        // Der tägliche Lauf schaltet die Passkey-Pflicht ein, sobald alles bereit ist; false = nur von Hand unter «System»
        'passkey_required' => env('EDUKSX_PASSKEY_REQUIRED', true),
    ],

    'rate_limit' => ['api' => (int) env('EDUKSX_RATE_LIMIT_API', 120)],

    // nur die öffentlichen Pflichtseiten und nur in Produktion
    'search_index' => [
        'enabled' => true,
        'public_paths' => ['/hilfe', '/datenschutz', '/rechtliches', '/impressum', '/ki', '/versionen', '/entwickler'],
        'asset_paths' => ['/build/'],
        'setting' => null,
    ],

    'security_headers' => [
        'frame_src' => ["'none'"],
        'hsts' => 'max-age=31536000; includeSubDomains',
    ],

    // nur gleiche Herkunft (API-Standard C6)
    'cors' => [
        'paths' => ['api/*'],
        'allowed_methods' => ['GET', 'HEAD', 'OPTIONS'],
        'allowed_origins' => [],
        'allowed_origins_patterns' => [],
        'allowed_headers' => ['Accept', 'Accept-Language', 'Content-Type', 'If-None-Match', 'X-Request-Id'],
        'exposed_headers' => ['ETag', 'EduKSX-Release', 'Retry-After', 'X-Request-Id'],
        'max_age' => 86400,
        'supports_credentials' => false,
    ],
];
