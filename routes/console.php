<?php

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schedule;

// Fristen (TIM-P-04) nachts, ausserhalb der üblichen Arbeitszeit
Schedule::command('time:loeschfristen --ausfuehren')->dailyAt('02:30')->withoutOverlapping()->onOneServer()
    ->onFailure(fn () => Log::error('time.retention.failed'));
Schedule::command('queue:prune-failed --hours=720')->dailyAt('02:45');
