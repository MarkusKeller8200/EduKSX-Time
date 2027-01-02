<?php

namespace Tests\Feature;

use App\Enums\CalendarDayKind;
use App\Enums\Role;
use App\Models\Absence;
use App\Models\AbsenceType;
use App\Models\AdminRequest;
use App\Models\AnnualPlan;
use App\Models\AnnualWorkEntry;
use App\Models\BalanceAdjustment;
use App\Models\Booking;
use App\Models\BookingCorrection;
use App\Models\BookingType;
use App\Models\CalendarDay;
use App\Models\DeviceSession;
use App\Models\MonthClosing;
use App\Models\Organization;
use App\Models\SupervisorAssignment;
use App\Models\User;
use App\Models\WorkingTimeRule;
use App\Models\Workplace;
use App\Models\WorkSchedule;
use Closure;
use EduKSX\Core\Accounts\FactorReset;
use EduKSX\Core\OrganizationContext;
use EduKSX\Core\Testing\AssertsRouteMatrix;
use EduKSX\Core\Testing\RouteMatrix;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Str;

/** Jede Route weist ohne Anmeldung, mit zu tiefer Rolle und mit fremder Kennung ab (API-Guideline C10 Nr. 5; #46). */
final class RouteMatrixTest extends TimeTestCase
{
    use AssertsRouteMatrix;

    private const OWN = 'jedes Konto sieht und ändert nur sich selbst; eine fremde Kennung nimmt die Route nicht an';

    private const SCHOOL = 'ohne Kennung im Pfad; gespeichert und gelesen wird nur in der eigenen Schule (test_schulen_sind_getrennt)';

    private const SIGN_IN = 'Teil der Anmeldung; prüft Passwort, Code, Passkey oder einen einmaligen Link selbst';

    private User $member;

    private User $reader;

    public function test_jede_route_weist_unbefugte_ab(): void
    {
        $this->withoutMiddleware(ThrottleRequests::class);
        $school = Organization::query()->create(['name' => 'Andere Schule']);
        $this->reader = $this->person();
        $this->member = $this->person();
        $other = $this->person();
        $leader = $this->supervisorOf($this->member);
        $otherLeader = $this->supervisorOf($other);
        $admin = $this->person(Role::Admin);
        $editor = $this->person(Role::Editor);
        $foreign = User::factory()->withTwoFactor()->create(['organization_id' => $school->id, 'role' => Role::Admin]);

        $matrix = RouteMatrix::make(login: '/anmelden');
        foreach (['lesend' => $this->reader, 'andere Person' => $other, 'Leitung' => $leader, 'andere Leitung' => $otherLeader, 'Verwaltung' => $editor, 'Administration' => $admin, 'andere Schule' => $foreign] as $name => $user) {
            $matrix->actor($name, function () use ($user): void {
                OrganizationContext::set(null);
                $this->signIn($user)->withHeaders(['X-EduKSX-App' => 'time']);
            });
        }
        $this->publicRoutes($matrix);
        $this->ownRoutes($matrix);
        $this->teamRoutes($matrix);
        $this->schoolRoutes($matrix);
        $this->accountRoutes($matrix);
        $this->assertRouteMatrix($matrix);
    }

    private function publicRoutes(RouteMatrix $matrix): void
    {
        foreach (['/hilfe', '/datenschutz', '/rechtliches', '/impressum', '/ki', '/versionen', '/entwickler', '/api/docs', '/sitemap', '/stempeln', '/api/postman.json', '/openapi/time-v1.json', '/robots.txt', '/sitemap.xml', '/.well-known/eduksx-module.json', '/health', '/up'] as $path) {
            $matrix->public("GET {$path}", 'öffentliche Seite oder Datei ohne Personendaten');
        }
        $matrix->public('GET|POST|PUT|PATCH|DELETE|OPTIONS|QUERY /', 'leitet nur weiter')
            ->public('POST /abmelden', 'führt auch angemeldet zur Anmeldeseite')
            ->public('GET /metrics', 'prüft das eigene Zugriffstoken')
            ->public('GET|PUT /storage/{path}', 'nur mit signierter Adresse; das Modul legt dort nichts ab');
        foreach (['GET|POST /anmelden', 'GET|POST /anmelden/code', 'POST /anmelden/code/passkey', 'POST /anmelden/code/passkey/optionen', 'GET|POST /anmelden/einrichten', 'POST /anmelden/einrichten/passkey', 'POST /anmelden/einrichten/passkey/optionen', 'POST /anmelden/passkey', 'POST /anmelden/passkey/optionen', 'GET /anmelden/passkey-codes', 'GET|POST /anmelden/passkey-einrichten', 'GET|POST /anmelden/passkey-neu', 'POST /anmelden/passkey-neu/optionen', 'GET|POST /anmelden/passkey-verloren', 'GET|POST /anmelden/passwort/{user}', 'GET /anmelden/zweiter-faktor/{user}', 'GET|POST /konto/passkey-einrichten/{token}', 'GET|POST /konto/zweiter-faktor/{token}'] as $route) {
            $matrix->public($route, self::SIGN_IN);
        }
    }

    private function ownRoutes(RouteMatrix $matrix): void
    {
        foreach (['GET /verlauf', 'GET /abwesenheiten', 'GET /korrekturen', 'GET /monat/{month?}', 'GET /jahr', 'GET /konto', 'GET|POST /geraete/verbinden', 'GET /anmelden/wiederherstellung', 'PUT /konto/passwort', 'POST /konto/bestaetigung', 'POST /konto/bestaetigung/optionen', 'POST /konto/passkeys/geprueft', 'POST /konto/wiederherstellungscodes', 'POST /anmelden/einrichten/schluessel'] as $route) {
            $matrix->guarded($route, 'Leitung', because: self::OWN);
        }
        foreach (['status', 'bookings', 'history', 'absences', 'booking-corrections', 'annual-work-entries', 'devices', 'export', 'push-subscription'] as $path) {
            $matrix->guarded("GET /api/v1/me/{$path}", 'lesend', because: self::OWN, json: true);
        }
        foreach (['POST /api/v1/me/bookings', 'POST /api/v1/me/bookings/batch', 'POST /api/v1/me/bookings/clock-out-backdate', 'PUT /api/v1/me/push-subscription', 'DELETE /api/v1/me/push-subscription', 'POST /api/v1/me/absences', 'POST /api/v1/me/booking-corrections', 'POST /api/v1/me/annual-work-entries'] as $route) {
            $matrix->guarded($route, 'lesend', because: self::OWN, json: true);
        }
        foreach (['POST /api/v1/me/step-up', 'POST /api/v1/me/email-confirmation'] as $route) {
            $matrix->guarded($route, 'Leitung', because: self::OWN, json: true);
        }
        $matrix->guarded('GET /api/v1/me/days/{date}', 'lesend', because: self::OWN, parameters: fn () => ['date' => '2027-01-12'], json: true)
            ->guarded('GET /api/v1/me/month-closings/{month}', 'lesend', because: self::OWN, parameters: fn () => ['month' => '2027-01'], json: true)
            ->guarded('POST /api/v1/me/month-closings/{month}/submission', 'lesend', because: self::OWN, parameters: fn () => ['month' => '2027-01'], json: true);
        $own = [
            'POST /api/v1/me/bookings/{id}/cancellation' => fn () => Booking::query()->create(['user_id' => $this->reader->id, 'booking_type_id' => BookingType::query()->value('id'), 'booking_kind' => 'clock_in', 'booked_at' => now(), 'work_on' => '2027-01-12', 'origin' => 'web', 'received_at' => now()]),
            'GET /api/v1/me/annual-plans/{id}' => fn () => AnnualPlan::query()->create(['user_id' => $this->reader->id, 'starts_on' => '2026-08-01', 'ends_on' => '2027-07-31', 'teaching_minutes' => 97440, 'school_minutes' => 3600, 'collaboration_minutes' => 3000, 'training_minutes' => 1800]),
            'DELETE /api/v1/me/annual-work-entries/{id}' => fn () => AnnualWorkEntry::query()->create(['user_id' => $this->reader->id, 'worked_on' => '2027-01-11', 'category' => 'school', 'minutes' => 60]),
            'DELETE /api/v1/me/absences/{id}' => fn () => $this->absence($this->reader),
            'DELETE /api/v1/me/booking-corrections/{id}' => fn () => $this->correction($this->reader),
            'DELETE /api/v1/me/devices/{id}' => fn () => DeviceSession::query()->create(['user_id' => $this->reader->id, 'installation_id' => (string) Str::uuid7(), 'label' => 'Handy', 'token_hash' => hash('sha256', Str::random()), 'last_used_on' => '2027-01-12', 'expires_at' => now()->addDays(90)]),
        ];
        foreach ($own as $route => $create) {
            $matrix->guarded($route, 'lesend', foreign: 'andere Person', because: 'jedes Konto darf die eigenen Einträge ändern', parameters: $this->id($create), json: true);
        }
        // Die Kennung eines fremden Passkeys prüft PasskeyTest; ohne eigenen Passkey antwortet die Route auch der Person selbst mit 404
        $matrix->public('PUT|DELETE /konto/passkeys/{id}', 'verlangt die Anmeldung, geprüft in PasskeyTest und test_eigene_passkeys_nur_angemeldet');
    }

    private function teamRoutes(RouteMatrix $matrix): void
    {
        $matrix->guarded('GET /team', 'Leitung', 'Administration')
            ->guarded('GET /team/{user}/{month?}', 'Leitung', 'Administration', 'andere Leitung', parameters: fn () => ['user' => $this->member->id])
            ->guarded('GET /api/v1/org/team/month-closings', 'Leitung', 'Administration', json: true);
        $closing = fn () => MonthClosing::query()->updateOrCreate(['user_id' => $this->member->id, 'month_on' => '2026-12-01'], ['status' => 'submitted', 'target_minutes' => 0, 'actual_minutes' => 0, 'absence_minutes' => 0, 'adjustment_minutes' => 0, 'carried_minutes' => 0, 'total_minutes' => 0, 'vacation_taken_tenths' => 0, 'vacation_remaining_tenths' => 0, 'submitted_at' => now()]);
        $team = [
            'POST /api/v1/org/team/month-closings/{id}/approval' => [$closing, []],
            'POST /api/v1/org/team/month-closings/{id}/return' => [$closing, ['note' => 'Bitte prüfen']],
            'POST /api/v1/org/team/absences/{id}/decision' => [fn () => $this->absence($this->member), ['approve' => true]],
            'POST /api/v1/org/team/booking-corrections/{id}/decision' => [fn () => $this->correction($this->member), ['approve' => true]],
        ];
        foreach ($team as $route => [$create, $data]) {
            $matrix->guarded($route, 'Leitung', 'Administration', 'andere Leitung', parameters: $this->id($create), data: fn () => $data, json: true);
        }
    }

    private function schoolRoutes(RouteMatrix $matrix): void
    {
        foreach (['regeln', 'arten', 'arbeitsorte', 'kalender', 'personen', 'monate'] as $path) {
            $matrix->guarded("GET /verwaltung/{$path}", 'Verwaltung', ['lesend', 'Leitung']);
        }
        $matrix->guarded('GET /verwaltung/personen/{user}', 'Verwaltung', 'Leitung', 'andere Schule', parameters: fn () => ['user' => $this->member->id])
            ->guarded('GET /verwaltung/monate/{month}/export', 'Verwaltung', 'Leitung', because: self::SCHOOL, parameters: fn () => ['month' => '2026-12']);
        foreach (['working-time-rules', 'booking-types', 'absence-types', 'calendar-days', 'workplaces'] as $path) {
            $matrix->guarded("GET /api/v1/org/{$path}", 'lesend', because: self::SCHOOL, json: true)
                ->guarded("POST /api/v1/org/{$path}", 'Verwaltung', 'Leitung', because: self::SCHOOL, json: true);
        }
        foreach (['GET /api/v1/org/work-schedules', 'GET /api/v1/org/month-closings', 'POST /api/v1/org/calendar-days/import', 'POST /api/v1/org/work-schedules', 'PUT /api/v1/org/vacation-entitlements', 'POST /api/v1/org/balance-adjustments', 'POST /api/v1/org/opening-imports', 'POST /api/v1/org/supervisor-assignments', 'PUT /api/v1/org/annual-plans'] as $route) {
            $matrix->guarded($route, 'Verwaltung', 'Leitung', because: self::SCHOOL, json: true);
        }
        $records = [
            'PUT|DELETE /api/v1/org/working-time-rules/{id}' => fn () => WorkingTimeRule::query()->create([...WorkingTimeRule::query()->firstOrFail()->only(['daily_target_minutes', 'break_steps', 'undo_seconds', 'max_backdate_days']), 'valid_from' => '2027-02-'.(string) (10 + WorkingTimeRule::query()->count())]),
            'PUT /api/v1/org/booking-types/{id}' => fn () => BookingType::query()->firstOrFail(),
            'PUT /api/v1/org/absence-types/{id}' => fn () => AbsenceType::query()->firstOrFail(),
            'PUT|DELETE /api/v1/org/calendar-days/{id}' => fn () => CalendarDay::query()->firstOrCreate(['starts_on' => '2027-03-10', 'kind' => CalendarDayKind::DayOff], ['ends_on' => '2027-03-10', 'name' => 'Frei', 'target_percent' => 0]),
            'PUT|DELETE /api/v1/org/workplaces/{id}' => fn () => Workplace::query()->create(['name' => 'Haus '.Str::random(6), 'latitude_e6' => 47370000, 'longitude_e6' => 8540000, 'radius_meters' => 150]),
            'PUT|DELETE /api/v1/org/work-schedules/{id}' => fn () => WorkSchedule::query()->where('user_id', $this->member->id)->firstOr(fn () => WorkSchedule::query()->firstOrFail()),
            'DELETE /api/v1/org/balance-adjustments/{id}' => fn () => BalanceAdjustment::query()->create(['user_id' => $this->member->id, 'effective_on' => '2027-01-01', 'adjustment_kind' => 'opening', 'minutes' => 120, 'reason' => 'Vortrag']),
            'DELETE /api/v1/org/supervisor-assignments/{id}' => fn () => SupervisorAssignment::query()->firstOrFail(),
        ];
        foreach ($records as $route => $create) {
            $matrix->guarded($route, 'Verwaltung', 'Leitung', 'andere Schule', parameters: $this->id($create), json: true);
        }
    }

    private function accountRoutes(RouteMatrix $matrix): void
    {
        $matrix->guarded('GET /admin/benutzer', 'Administration', ['Verwaltung', 'Leitung'])
            ->guarded('GET /admin/system', 'Administration', ['Verwaltung', 'Leitung']);
        foreach (['GET /api/v1/org/users', 'POST /api/v1/org/users', 'GET /api/v1/org/imprint', 'PUT /api/v1/org/imprint', 'PUT /api/v1/org/passkey-requirement'] as $route) {
            $matrix->guarded($route, 'Administration', ['Verwaltung', 'Leitung'], because: self::SCHOOL, json: true);
        }
        $account = fn () => User::factory()->create();
        $request = fn () => AdminRequest::query()->create(['user_id' => $account()->id, 'requested_by_id' => $this->person(Role::Admin, false)->id, 'access_version' => str_repeat('a', 64), 'expires_at' => now()->addDays(7)]);
        $reset = function (): FactorReset {
            $reset = new FactorReset;
            $user = User::factory()->withTwoFactor()->create();
            $reset->forceFill(['organization_id' => $user->organization_id, 'account_id' => $user->id, 'requested_by_id' => $this->person(Role::Admin, false)->id, 'status' => 'pending', 'expires_at' => now()->addDays(7)])->save();

            return $reset;
        };
        $accounts = [
            'PUT /api/v1/org/users/{id}' => [$account, ['name' => 'Kim Muster', 'email' => 'kim.muster@schule.example', 'role' => 'reader']],
            'PUT /api/v1/org/users/{id}/active' => [$account, ['is_active' => true]],
            'POST /api/v1/org/users/{id}/email-confirmation' => [$account, []],
            'POST /api/v1/org/users/{id}/setup-link' => [$account, []],
            'POST /api/v1/org/users/{id}/two-factor-link' => [$account, []],
            'DELETE /api/v1/org/users/{id}/two-factor' => [$account, []],
            'PUT|DELETE /api/v1/org/users/{id}/passkey-exception' => [$account, ['days' => 5]],
            'POST /api/v1/org/admin-requests/{id}/confirm' => [$request, []],
            'DELETE /api/v1/org/admin-requests/{id}' => [$request, []],
            'POST /api/v1/org/factor-resets/{id}/confirm' => [$reset, []],
            'DELETE /api/v1/org/factor-resets/{id}' => [$reset, []],
        ];
        foreach ($accounts as $route => [$create, $data]) {
            $matrix->guarded($route, 'Administration', ['Verwaltung', 'Leitung'], 'andere Schule', parameters: $this->id($create), data: fn () => $data, json: true);
        }
    }

    public function test_eigene_passkeys_nur_angemeldet(): void
    {
        $path = '/konto/passkeys/'.Str::uuid7();
        $this->putJson($path, ['label' => 'X'])->assertUnauthorized();
        $this->deleteJson($path)->assertUnauthorized();
        $this->signIn($this->person());
        $this->deleteJson($path)->assertStatus(423);   // ohne zweiten Faktor ist nichts zu löschen
    }

    /** @return Closure(): array{id: string} */
    private function id(Closure $create): Closure
    {
        return function () use ($create): array {
            OrganizationContext::set($this->member->organization_id);

            return ['id' => (string) $create()->getKey()];
        };
    }

    private function absence(User $user): Absence
    {
        return Absence::query()->create(['user_id' => $user->id, 'absence_type_id' => AbsenceType::query()->where('type_key', 'ferien')->value('id'), 'valid_from' => '2027-04-12', 'valid_until' => '2027-04-14', 'status' => 'requested']);
    }

    private function correction(User $user): BookingCorrection
    {
        return BookingCorrection::query()->create(['user_id' => $user->id, 'work_on' => '2027-01-11', 'proposed_bookings' => [], 'reason' => 'Vergessen', 'status' => 'requested']);
    }
}
