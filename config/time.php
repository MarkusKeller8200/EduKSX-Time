<?php

/*
| Einstellungen des Moduls time. Fachliche Regeln (Tagessoll, Pause, Fristen) stehen mit Gültigkeit in der Datenbank
| (working_time_rules); hier stehen nur die Vorgaben für die Einrichtung und technische Grenzen.
*/
return [
    // Organisation der Instanz (KONZEPT-MANDANTEN V1: eine Schule, eine Instanz)
    'organization_id' => env('EDUKSX_ORGANIZATION_ID', '01937a00-0000-7000-8000-000000000001'),
    'organization_name' => env('TIME_ORGANIZATION_NAME', 'Musterschule'),

    'timezone' => env('TIME_TIMEZONE', 'Europe/Zurich'),

    // Vorgaben der ersten Regel (TI2, TIM-F-03). ZU PRÜFEN: Sollzeit und Pausenregel mit dem Personalrecht
    'defaults' => [
        'daily_target_minutes' => 504,
        'break_steps' => [['after_minutes' => 300, 'break_minutes' => 30]],
        'undo_seconds' => 120,
        'max_backdate_days' => 7,
        'vacation_days' => 25,
    ],

    'bookings' => [
        'clock_tolerance_seconds' => 300,       // TIM-NF-03: grössere Abweichung der Gerätezeit wird markiert
        'max_offline_days' => 14,               // älter nimmt der Server keine Buchung aus der Warteschlange an
        'max_shift_hours' => 16,                // so lange nach dem Kommen darf ein nachgetragenes Gehen liegen
        'batch_limit' => 200,
    ],

    // Gerätesitzung fürs Stempeln (TI4)
    'device' => [
        'cookie' => 'eduksx_time_device',
        'lifetime_days' => (int) env('TIME_DEVICE_LIFETIME_DAYS', 90),
        'max_months' => 12,                     // AN19: danach neu anmelden, auch bei täglicher Benutzung
        'max_per_user' => 5,
    ],

    // Mittagshinweise bei geschlossener App (TIM-F-18): Schlüssel der Instanz und zugelassene Dienste (Google, Mozilla, Apple)
    'push' => [
        // In Produktion aus, bis Bekanntgabe ins Ausland und Freiwilligkeit geklärt sind (KONZEPT-PLATTFORM 4.2)
        'enabled' => filter_var(env('TIME_PUSH', ! in_array(env('APP_ENV', 'production'), ['production', 'prod'], true)), FILTER_VALIDATE_BOOL),
        'key_file' => storage_path('app/private/web-push.json'),
        'hosts' => ['fcm.googleapis.com', '*.push.services.mozilla.com', '*.push.apple.com'],
    ],

    'accounts' => [
        'setup_link_hours' => 72,
    ],

    // Lehrpersonen (TIM-F-17, ST-Z21). ZU PRÜFEN: Werte mit dem Berufsauftrag des Kantons Zürich
    'annual' => [
        'carry_max_minutes' => 300 * 60,
        'carry_min_minutes' => -50 * 60,
        'absence_threshold_days' => 30,
    ],

    // Fristen in Monaten (TIM-P-04, G-04; ZU PRÜFEN). Löschung: php artisan time:loeschfristen
    'retention' => [
        'backup_days' => 30,                    // Sicherungen vor dem Start des Containers (nur SQLite)
        'working_time_months' => (int) env('TIME_RETENTION_MONTHS', 60),
        'device_session_days' => 30,
        'outbox_days' => 30,
    ],

    'footer' => [
        'repository' => 'https://github.com/MarkusKeller8200/EduKSX-Time',
        'issues' => env('TIME_ISSUES_URL', 'https://github.com/MarkusKeller8200/EduKSX-Time/issues'),
        // Übersichtsseite des Repositorys und Sponsorseite (KONZEPT-MODULVORLAGE W11, W12); leer blendet den Link aus
        'pages' => env('TIME_PAGES_URL', 'https://markuskeller8200.github.io/EduKSX-Time/'),
        'sponsor' => env('TIME_SPONSOR_URL', 'https://ko-fi.com/markussxch'),
        'build' => env('TIME_BUILD'),
    ],

    'version' => [
        'stage' => env('APP_STUFE', 'dev'),
        'dev' => env('APP_VERSION'),
    ],

    // Erfundene Testdaten und Hinweis auf jeder Seite; in Produktion immer aus
    'demo' => (bool) env('TIME_DEMO', false) && ! in_array(env('APP_ENV'), ['production', 'prod'], true),
];
