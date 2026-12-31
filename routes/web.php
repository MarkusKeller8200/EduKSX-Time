<?php

use App\Http\Controllers\Auth\DeviceController;
use App\Http\Controllers\Auth\FactorResetController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasskeyController;
use App\Http\Controllers\Auth\PasskeySetupController;
use App\Http\Controllers\Auth\PasswordController;
use App\Http\Controllers\Auth\TwoFactorController;
use App\Http\Controllers\Pages\AdminPages;
use App\Http\Controllers\Pages\OwnPages;
use App\Http\Controllers\Pages\PublicPages;
use App\Http\Controllers\Pages\TeamPages;
use Illuminate\Support\Facades\Route;

// Anmeldung (KONZEPT-ANMELDUNG §3)
Route::middleware('guest')->group(function (): void {
    Route::get('/anmelden', [LoginController::class, 'create'])->name('login');
    Route::post('/anmelden', [LoginController::class, 'store'])->middleware('throttle:login')->name('login.store');
    Route::get('/anmelden/code', [TwoFactorController::class, 'challenge'])->name('login.code');
    Route::post('/anmelden/code', [TwoFactorController::class, 'verify'])->middleware('throttle:login')->name('login.verify');
    // Passkeys: Sitzung gesperrt, damit zwei gleichzeitige Anfragen nicht dieselbe Aufgabe lesen
    Route::controller(PasskeyController::class)->prefix('/anmelden')->middleware('throttle:login')->group(function (): void {
        Route::post('/passkey/optionen', 'loginOptions')->block(5, 5);
        Route::post('/passkey', 'login')->block(5, 5);
        Route::post('/code/passkey/optionen', 'secondFactorOptions')->block(5, 5);
        Route::post('/code/passkey', 'secondFactor')->block(5, 5);
    });
});
// Links der Administration, auch in einer offenen Sitzung
Route::get('/anmelden/passwort/{user}', [PasswordController::class, 'show'])->whereUuid('user')->name('password.setup');
Route::post('/anmelden/passwort/{user}', [PasswordController::class, 'store'])->whereUuid('user')->middleware('throttle:login')->name('password.store');
Route::get('/anmelden/zweiter-faktor/{user}', [TwoFactorController::class, 'link'])->whereUuid('user')->middleware('throttle:login')->name('two-factor.link');
// Link aus der Mail nach dem Zurücksetzen, mit persönlich übergebenem Code (eduksx.account_management.link)
Route::controller(FactorResetController::class)->prefix('/konto/zweiter-faktor')->middleware('throttle:login')->group(function (): void {
    Route::get('/{token}', 'show')->where('token', '[A-Za-z0-9]{64}')->name('factor-reset.show');
    Route::post('/{token}', 'store')->where('token', '[A-Za-z0-9]{64}')->name('factor-reset.store');
});
// Passkey-Pflicht: ersten Passkey einrichten oder einen verlorenen ersetzen (KONZEPT-ANMELDUNG §3d); Sitzung gesperrt
Route::controller(PasskeySetupController::class)->middleware(['personal', 'throttle:passkey-setup'])->group(function (): void {
    Route::get('/anmelden/passkey-einrichten', 'start')->name('passkey-setup.start');
    Route::post('/anmelden/passkey-einrichten', 'begin')->middleware('throttle:login')->block(5, 5);
    Route::get('/konto/passkey-einrichten/{token}', 'link')->where('token', '[A-Za-z0-9]{64}')->name('passkey-setup.link');
    Route::post('/konto/passkey-einrichten/{token}', 'openLink')->where('token', '[A-Za-z0-9]{64}')->middleware('throttle:login')->block(5, 5);
    Route::get('/anmelden/passkey-verloren', 'lost')->name('passkey-setup.lost');
    Route::post('/anmelden/passkey-verloren', 'requestRecovery')->middleware('throttle:login');
    Route::get('/anmelden/passkey-neu', 'form')->name('passkey-setup.form');
    Route::post('/anmelden/passkey-neu/optionen', 'options')->block(5, 5);
    Route::post('/anmelden/passkey-neu', 'complete')->block(10, 10);
    Route::get('/anmelden/passkey-codes', 'codes')->name('passkey-setup.codes');
});

// zweiter Faktor einrichten: im ersten Schritt der Anmeldung oder angemeldet unter «Konto»
Route::middleware('personal')->group(function (): void {
    Route::get('/anmelden/einrichten', [TwoFactorController::class, 'setup'])->name('two-factor.setup');
    Route::post('/anmelden/einrichten', [TwoFactorController::class, 'confirm'])->middleware('throttle:login')->name('two-factor.confirm');
    Route::controller(PasskeyController::class)->prefix('/anmelden/einrichten/passkey')->middleware('throttle:login')->group(function (): void {
        Route::post('/optionen', 'registrationOptions')->block(5, 5);
        Route::post('/', 'register')->block(5, 5);
    });
});

Route::middleware('auth')->group(function (): void {
    Route::post('/abmelden', [LoginController::class, 'destroy'])->name('logout');
    Route::get('/anmelden/wiederherstellung', [TwoFactorController::class, 'codes'])->name('two-factor.codes');
    Route::middleware('personal')->group(function (): void {
        Route::put('/konto/passwort', [PasswordController::class, 'update'])->middleware('throttle:login')->name('password.update');
        Route::controller(PasskeyController::class)->prefix('/konto')->middleware('throttle:login')->group(function (): void {
            Route::post('/bestaetigung/optionen', 'stepUpOptions')->block(5, 5);
            Route::post('/bestaetigung', 'stepUp')->block(5, 5);
            Route::post('/passkeys/geprueft', 'acknowledge');
            Route::put('/passkeys/{id}', 'rename')->whereUuid('id');
            Route::delete('/passkeys/{id}', 'destroy')->whereUuid('id');
            Route::post('/wiederherstellungscodes', 'recoveryCodes');
        });
        Route::post('/anmelden/einrichten/schluessel', [TwoFactorController::class, 'start'])->middleware('throttle:login')->name('two-factor.start');
        Route::get('/geraete/verbinden', [DeviceController::class, 'create'])->name('devices.create');
        Route::post('/geraete/verbinden', [DeviceController::class, 'store'])->name('devices.store');
    });

    Route::controller(OwnPages::class)->middleware('can:own_time.read')->group(function (): void {
        Route::get('/verlauf', 'history')->name('history');
        Route::get('/abwesenheiten', 'absences')->name('absences');
        Route::get('/korrekturen', 'corrections')->name('corrections');
        Route::get('/monat/{month?}', 'month')->where('month', '\d{4}-(0[1-9]|1[0-2])')->name('month');
        Route::get('/jahr', 'annual')->name('annual');
        Route::get('/konto', 'account')->name('account');
    });

    Route::controller(TeamPages::class)->middleware('can:team_time.read_team')->prefix('team')->group(function (): void {
        Route::get('/', 'index')->name('team');
        Route::get('/{user}/{month?}', 'member')->whereUuid('user')->where('month', '\d{4}-(0[1-9]|1[0-2])')->name('team.member');
    });

    Route::controller(AdminPages::class)->group(function (): void {
        Route::prefix('verwaltung')->group(function (): void {
            Route::middleware('can:people.read_schedules')->group(function (): void {
                Route::get('/personen', 'people')->name('people');
                Route::get('/personen/{user}', 'person')->whereUuid('user')->name('people.show');
            });
            Route::middleware('can:time_rules.write')->group(function (): void {
                Route::get('/regeln', 'rules')->name('rules');
                Route::get('/arten', 'types')->name('types');
                Route::get('/arbeitsorte', 'workplaces')->name('workplaces');
                Route::get('/kalender', 'calendar')->name('calendar');
            });
            Route::middleware('can:month_closings.read_totals')->group(function (): void {
                Route::get('/monate', 'months')->name('months');
                Route::get('/monate/{month}/export', 'exportMonth')->where('month', '\d{4}-(0[1-9]|1[0-2])')->name('months.export');
            });
        });
        Route::get('/admin/benutzer', 'users')->middleware('can:accounts.manage')->name('admin.users');
        Route::get('/admin/system', 'system')->middleware('can:system.read')->name('admin.system');
    });
});

// Pflichtseiten ohne Anmeldung, ohne Personendaten
Route::controller(PublicPages::class)->group(function (): void {
    Route::get('/hilfe', 'help')->name('help');
    Route::get('/datenschutz', 'privacy')->name('privacy');
    Route::get('/rechtliches', 'legal')->name('legal');
    Route::get('/impressum', 'imprint')->name('imprint');
    Route::get('/ki', 'ai')->name('ai');
    Route::get('/versionen', 'versions')->name('versions');
    Route::get('/entwickler', 'developers')->name('developers');
    Route::get('/api/docs', 'api')->name('api.docs');
    Route::get('/sitemap', 'sitemap')->name('sitemap');
});
