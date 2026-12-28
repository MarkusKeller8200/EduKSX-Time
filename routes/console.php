<?php

use App\Time\LocalTime;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schedule;

// Fristen (TIM-P-04) nachts, ausserhalb der üblichen Arbeitszeit
Schedule::command('time:loeschfristen --ausfuehren')->dailyAt('02:30')->withoutOverlapping()->onOneServer()
    ->onFailure(fn () => Log::error('time.retention.failed'));
// Mittagshinweise bei geschlossener App (TIM-F-18), werktags rund um den Mittag
Schedule::command('time:mittagshinweise')->everyMinute()->weekdays()->timezone(LocalTime::zone())->between('11:44', '15:59')->withoutOverlapping(5)->onOneServer();
// Mails des Moduls und des Core, z. B. zu Notfallkonten; ein eigener Dienst für die Warteschlange ist nicht nötig
Schedule::command('queue:work --stop-when-empty --tries=3 --backoff=60 --max-time=50')->everyMinute()->withoutOverlapping(5)->onOneServer()->runInBackground();
Schedule::command('queue:prune-failed --hours=720')->dailyAt('02:45');
