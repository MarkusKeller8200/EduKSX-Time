<?php

use App\Http\Controllers\Api\MeController;
use App\Http\Controllers\Api\PeopleController;
use App\Http\Controllers\Api\PushController;
use App\Http\Controllers\Api\RulesController;
use App\Http\Controllers\Api\SettingsController;
use App\Http\Controllers\Api\StampingController;
use App\Http\Controllers\Api\TeamController;
use App\Http\Controllers\Api\UserController;
use App\Http\Controllers\Api\WorkplaceController;
use Illuminate\Support\Facades\Route;

Route::pattern('id', '[0-9a-fA-F]{8}(-[0-9a-fA-F]{4}){3}-[0-9a-fA-F]{12}');
Route::pattern('month', '\d{4}-(0[1-9]|1[0-2])');

// Stempeln: normale Anmeldung oder Gerätesitzung (TI4)
Route::middleware(['stamping', 'throttle:stamping'])->prefix('me')->controller(StampingController::class)->group(function (): void {
    Route::get('status', 'status');
    Route::post('bookings', 'store');
    Route::post('bookings/batch', 'batch');
    Route::post('bookings/{id}/cancellation', 'cancel');
    Route::post('bookings/clock-out-backdate', 'backdate');
    Route::get('days/{date}', 'day');
});
Route::middleware(['stamping', 'throttle:stamping'])->prefix('me')->controller(PushController::class)->group(function (): void {
    Route::get('push-subscription', 'show');
    Route::put('push-subscription', 'update');
    Route::delete('push-subscription', 'destroy');
});

Route::middleware(['auth', 'throttle:api'])->group(function (): void {
    Route::prefix('me')->controller(MeController::class)->group(function (): void {
        Route::middleware('can:own_time.read')->group(function (): void {
            Route::get('bookings', 'bookings');
            Route::get('history', 'history');
            Route::get('absences', 'absences');
            Route::get('booking-corrections', 'corrections');
            Route::get('month-closings/{month}', 'month');
            Route::get('annual-plans/{id}', 'annual');
            Route::get('annual-work-entries', 'annualEntries');
            Route::get('devices', 'devices');
            Route::get('export', 'export');
        });
        Route::middleware('can:own_time.write')->group(function (): void {
            Route::post('absences', 'storeAbsence');
            Route::delete('absences/{id}', 'withdrawAbsence');
            Route::post('booking-corrections', 'storeCorrection');
            Route::delete('booking-corrections/{id}', 'withdrawCorrection');
            Route::post('month-closings/{month}/submission', 'submitMonth');
            Route::post('annual-work-entries', 'storeAnnualEntry');
            Route::delete('annual-work-entries/{id}', 'destroyAnnualEntry');
            Route::delete('devices/{id}', 'revokeDevice');
        });
        Route::post('email-confirmation', 'confirmEmail')->middleware(['personal', 'eduksx.step-up']);
        Route::post('step-up', 'stepUp')->middleware('personal');
    });

    Route::prefix('org/team')->middleware('can:team_time.decide')->controller(TeamController::class)->group(function (): void {
        Route::get('month-closings', 'monthClosings');
        Route::post('month-closings/{id}/approval', 'approveMonth');
        Route::post('month-closings/{id}/return', 'returnMonth');
        Route::post('absences/{id}/decision', 'decideAbsence');
        Route::post('booking-corrections/{id}/decision', 'decideCorrection');
    });

    Route::prefix('org')->group(function (): void {
        Route::controller(RulesController::class)->group(function (): void {
            Route::middleware('can:time_rules.read')->group(function (): void {
                Route::get('working-time-rules', 'rules');
                Route::get('booking-types', 'bookingTypes');
                Route::get('absence-types', 'absenceTypes');
                Route::get('calendar-days', 'calendar');
            });
            Route::middleware('can:time_rules.write')->group(function (): void {
                Route::post('working-time-rules', 'storeRule');
                Route::put('working-time-rules/{id}', 'updateRule');
                Route::delete('working-time-rules/{id}', 'destroyRule');
                Route::post('booking-types', 'storeBookingType');
                Route::put('booking-types/{id}', 'updateBookingType');
                Route::post('absence-types', 'storeAbsenceType');
                Route::put('absence-types/{id}', 'updateAbsenceType');
                Route::post('calendar-days', 'storeCalendarDay');
                Route::put('calendar-days/{id}', 'updateCalendarDay');
                Route::delete('calendar-days/{id}', 'destroyCalendarDay');
                Route::post('calendar-days/import', 'importHolidays');
            });
        });
        Route::controller(WorkplaceController::class)->group(function (): void {
            Route::middleware('can:time_rules.read')->get('workplaces', 'index');
            Route::middleware('can:time_rules.write')->group(function (): void {
                Route::post('workplaces', 'store');
                Route::put('workplaces/{id}', 'update');
                Route::delete('workplaces/{id}', 'destroy');
            });
        });
        Route::controller(PeopleController::class)->group(function (): void {
            Route::middleware('can:people.read_schedules')->get('work-schedules', 'schedules');
            Route::middleware('can:people.write_schedules')->group(function (): void {
                Route::post('work-schedules', 'storeSchedule');
                Route::put('work-schedules/{id}', 'updateSchedule');
                Route::delete('work-schedules/{id}', 'destroySchedule');
                Route::put('vacation-entitlements', 'putEntitlement');
                Route::post('balance-adjustments', 'storeAdjustment');
                Route::post('opening-imports', 'importOpenings');
                Route::delete('balance-adjustments/{id}', 'destroyAdjustment');
                Route::post('supervisor-assignments', 'storeSupervisor')->middleware('eduksx.step-up');
                Route::delete('supervisor-assignments/{id}', 'endSupervisor')->middleware('eduksx.step-up');
                Route::put('annual-plans', 'putAnnualPlan');
            });
            Route::middleware('can:month_closings.read_totals')->get('month-closings', 'monthClosings');
        });
        Route::controller(SettingsController::class)->group(function (): void {
            Route::get('imprint', 'show')->middleware('can:system.read');
            Route::put('imprint', 'update')->middleware(['can:system.write', 'eduksx.step-up']);
            Route::put('passkey-requirement', 'setPasskeyRequirement')->middleware(['can:system.write', 'eduksx.step-up']);
        });
        Route::controller(UserController::class)->middleware('can:accounts.manage')->group(function (): void {
            Route::get('users', 'index');
            Route::middleware('eduksx.step-up')->group(function (): void {
                Route::post('users', 'store');
                Route::put('users/{id}', 'update');
                Route::put('users/{id}/active', 'setActive');
                Route::post('users/{id}/email-confirmation', 'confirmEmail');
                Route::post('users/{id}/setup-link', 'setupLink');
                Route::post('users/{id}/two-factor-link', 'twoFactorLink');
                Route::delete('users/{id}/two-factor', 'resetTwoFactor');
                Route::put('users/{id}/passkey-exception', 'grantException')->middleware('can:accounts.passkey_exception');
                Route::delete('users/{id}/passkey-exception', 'endException')->middleware('can:accounts.passkey_exception');
                Route::post('admin-requests/{id}/confirm', 'confirmAdmin')->whereUuid('id');
                Route::delete('admin-requests/{id}', 'rejectAdmin')->whereUuid('id');
                Route::post('factor-resets/{id}/confirm', 'confirmReset')->whereUuid('id')->middleware('can:accounts.reset_factor');
                Route::delete('factor-resets/{id}', 'rejectReset')->whereUuid('id')->middleware('can:accounts.reset_factor');
            });
        });
    });
});
