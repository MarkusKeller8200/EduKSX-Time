<?php

namespace Tests\Feature;

use App\Enums\EmploymentGroup;
use App\Enums\Role;
use App\Models\AbsenceType;
use App\Models\Booking;
use App\Models\CalendarDay;
use App\Models\MonthClosing;
use App\Models\User;
use App\Models\WorkingTimeRule;
use App\Models\WorkSchedule;
use App\Time\LocalTime;
use App\Time\PublicHolidays;
use EduKSX\Core\Http\ETag;
use Illuminate\Support\Facades\DB;

/** Schulverwaltung, Konten, Fristen und Befehle. */
final class AdministrationTest extends TimeTestCase
{
    /** @return array<string, mixed> */
    private function rule(string $from, int $target): array
    {
        return ['valid_from' => $from, 'daily_target_minutes' => $target, 'break_steps' => [['after_minutes' => 330, 'break_minutes' => 15]], 'undo_seconds' => 60, 'max_backdate_days' => 3];
    }

    public function test_neue_regel_aendert_vergangene_tage_nicht(): void
    {
        $user = $this->person();
        $this->signIn($this->person(Role::Editor))->postJson('/api/v1/org/working-time-rules', $this->rule('2027-02-01', 480))->assertCreated();
        $this->assertSame(504, $this->account($user)->day('2027-01-29')->targetMinutes);
        $this->assertSame(480, $this->account($user)->day('2027-02-01')->targetMinutes);
    }

    public function test_regel_vor_einem_eingereichten_monat_wird_abgelehnt(): void
    {
        $user = $this->person(from: '2026-12-01');
        $this->signIn($user)->postJson('/api/v1/me/month-closings/2026-12/submission')->assertCreated();
        $this->signIn($this->person(Role::Editor))->postJson('/api/v1/org/working-time-rules', $this->rule('2026-12-15', 480))->assertConflict()->assertJsonPath('code', 'month_locked');
        $rule = WorkingTimeRule::query()->firstOrFail();
        $this->withHeader('If-Match', ETag::forModel($rule))->putJson("/api/v1/org/working-time-rules/{$rule->id}", $this->rule('2020-01-01', 480))->assertConflict();
    }

    public function test_neues_arbeitsmodell_beendet_das_bisherige(): void
    {
        $user = $this->person();
        $body = ['user_id' => $user->id, 'valid_from' => '2027-03-01', 'employment_group' => 'staff', 'workload_percent' => 50, 'workdays' => [1, 3], 'daily_target_minutes' => 504, 'is_off_in_school_holidays' => false];
        $this->signIn($this->person(Role::Editor))->postJson('/api/v1/org/work-schedules', $body)->assertCreated();
        $this->assertSame('2027-02-28', WorkSchedule::query()->where('user_id', $user->id)->orderBy('valid_from')->value('valid_until'));
        $this->assertSame([504, 0], [$this->account($user)->day('2027-03-01')->targetMinutes, $this->account($user)->day('2027-03-02')->targetMinutes]);
        $this->postJson('/api/v1/org/work-schedules', [...$body, 'valid_from' => '2027-02-15', 'valid_until' => '2027-04-01'])->assertConflict();
    }

    public function test_ferien_vortrag_und_vorgesetzte(): void
    {
        $user = $this->person();
        $editor = $this->person(Role::Editor);
        $this->signIn($editor);
        $this->putJson('/api/v1/org/vacation-entitlements', ['user_id' => $user->id, 'year' => 2027, 'entitlement_days' => 25, 'carried_over_days' => 2.5])->assertOk()->assertJsonPath('carried_over_days', 2.5);
        $opening = ['user_id' => $user->id, 'effective_on' => '2027-01-01', 'adjustment_kind' => 'opening', 'minutes' => 90, 'reason' => 'Vortrag'];
        $this->postJson('/api/v1/org/balance-adjustments', $opening)->assertCreated();
        $this->postJson('/api/v1/org/balance-adjustments', $opening)->assertConflict();
        $this->assertSame(90, $this->account($user)->balanceAt('2027-01-01'));
        $this->postJson('/api/v1/org/supervisor-assignments', ['user_id' => $user->id, 'supervisor_id' => $editor->id, 'valid_from' => '2027-01-01'])->assertConflict()->assertJsonPath('code', 'self_assignment');
        $lead = $this->person();
        $this->postJson('/api/v1/org/supervisor-assignments', ['user_id' => $user->id, 'supervisor_id' => $lead->id, 'valid_from' => '2027-01-01'])->assertCreated();
        $this->assertTrue($lead->fresh()?->isSupervisor());
    }

    public function test_kalender(): void
    {
        $user = $this->person();
        $this->signIn($this->person(Role::Editor));
        $this->postJson('/api/v1/org/calendar-days', ['starts_on' => '2027-02-08', 'ends_on' => '2027-02-20', 'name' => 'Sportferien', 'kind' => 'school_holiday', 'target_percent' => 0])->assertCreated();
        $this->assertSame(504, $this->account($user)->day('2027-02-08')->targetMinutes);   // gilt nur für Modelle mit freien Schulferien
        $this->postJson('/api/v1/org/calendar-days', ['starts_on' => '2027-02-22', 'ends_on' => '2027-02-22', 'name' => 'Schulhausfest', 'kind' => 'day_off', 'target_percent' => 50])->assertCreated();
        $this->assertSame(252, $this->account($user)->day('2027-02-22')->targetMinutes);
        $this->postJson('/api/v1/org/calendar-days/import', ['year' => 2029])->assertCreated()->assertJsonPath('created', count(PublicHolidays::forYear(2029)));
        $this->postJson('/api/v1/org/calendar-days/import', ['year' => 2029])->assertCreated()->assertJsonPath('created', 0);
    }

    public function test_ostern(): void
    {
        $this->assertArrayHasKey('2027-03-26', PublicHolidays::forYear(2027));   // Karfreitag
        $this->assertArrayHasKey('2027-05-06', PublicHolidays::forYear(2027));   // Auffahrt
        $this->assertTrue(CalendarDay::query()->where('starts_on', '2027-03-29')->exists());
    }

    public function test_verwendete_abwesenheitsart_behaelt_ihre_wirkung(): void
    {
        $user = $this->person();
        $type = AbsenceType::query()->where('type_key', 'krankheit')->firstOrFail();
        $this->signIn($user)->postJson('/api/v1/me/absences', ['absence_type_id' => $type->id, 'valid_from' => '2027-01-12', 'valid_until' => '2027-01-12'])->assertCreated();
        $body = ['name' => 'Krankheit', 'sort_order' => 20, 'counts_as_target' => false, 'reduces_vacation' => false, 'needs_approval' => false, 'is_sensitive' => true, 'is_active' => true];
        $this->signIn($this->person(Role::Editor))->withHeader('If-Match', ETag::forModel($type))->putJson("/api/v1/org/absence-types/{$type->id}", $body)->assertConflict();
        $this->putJson("/api/v1/org/absence-types/{$type->id}", [...$body, 'counts_as_target' => true, 'name' => 'Krank'])->assertOk()->assertJsonPath('name', 'Krank');
    }

    public function test_konto_anlegen_verlangt_frische_bestaetigung(): void
    {
        $admin = $this->person(Role::Admin);
        $body = ['name' => 'Neue Person', 'email' => 'Neu@Schule.example', 'role' => 'reader'];
        $this->signIn($admin)->withSession(['eduksx.step_up_at' => 0])->postJson('/api/v1/org/users', $body)->assertStatus(423)->assertJsonPath('code', 'step_up_required');
        $this->signIn($admin);
        $response = $this->postJson('/api/v1/org/users', $body)->assertCreated()->assertJsonPath('email', 'neu@schule.example');
        $this->assertStringContainsString('/anmelden/passwort/', (string) $response->json('setup_link'));
        $this->postJson('/api/v1/org/users', $body)->assertUnprocessable()->assertJsonStructure(['errors' => ['email']]);
    }

    public function test_sperren_nie_das_eigene_konto(): void
    {
        $admin = $this->person(Role::Admin);
        $user = $this->person();
        $this->signIn($admin)->withHeader('If-Match', '*');
        $this->putJson("/api/v1/org/users/{$admin->id}/active", ['is_active' => false])->assertConflict();
        $this->putJson("/api/v1/org/users/{$user->id}/active", ['is_active' => false])->assertOk()->assertJsonPath('is_active', false);
    }

    public function test_export_entschaerft_formeln(): void
    {
        User::factory()->create(['name' => '=1+1']);
        $csv = $this->signIn($this->person(Role::Editor))->get('/verwaltung/monate/2026-12/export')->assertOk()->streamedContent();
        $this->assertStringContainsString("'=1+1", $csv);
        $this->assertDatabaseHas('security_events', ['action' => 'export.month_closings']);
    }

    public function test_impressum(): void
    {
        $this->signIn($this->person(Role::Admin))->putJson('/api/v1/org/imprint', ['operator' => 'Musterschule', 'address' => '', 'contact' => null, 'privacy_contact' => ''])->assertOk()->assertJsonPath('operator', 'Musterschule');
        $this->get('/impressum')->assertOk()->assertSee('Musterschule');
    }

    public function test_loeschfristen_lassen_den_saldo_gleich(): void
    {
        $user = $this->person(from: '2020-06-01');
        foreach (LocalTime::range('2020-06-01', '2020-06-05') as $date) {
            $this->workday($user, $date, until: '17:24');
        }
        $this->workday($user, '2027-01-11');
        $before = $this->account($user)->balanceAt('2027-01-11');
        $this->artisan('time:loeschfristen')->assertSuccessful();
        $this->assertSame(24, Booking::query()->count());
        $this->artisan('time:loeschfristen', ['--ausfuehren' => true])->assertSuccessful();
        $this->artisan('time:loeschfristen', ['--ausfuehren' => true])->assertSuccessful();
        $this->assertSame(4, Booking::query()->count());
        $this->assertSame($before, $this->account($user)->balanceAt('2027-01-11'));
    }

    public function test_einrichten_ist_wiederholbar(): void
    {
        $this->artisan('time:einrichten')->assertSuccessful();
        $this->assertSame([1, 1], [DB::table('organizations')->count(), DB::table('working_time_rules')->count()]);
    }

    public function test_erstes_konto_auf_dem_server(): void
    {
        $this->artisan('time:admin-anlegen', ['email' => 'chef@schule.example', 'name' => 'Ada Admin'])->expectsOutputToContain('/anmelden/passwort/')->assertSuccessful();
        $this->artisan('time:admin-anlegen', ['email' => 'keine-adresse', 'name' => 'X'])->assertFailed();
        $this->assertSame(Role::Admin, User::query()->where('email', 'chef@schule.example')->firstOrFail()->role);
    }

    public function test_demo_nie_ohne_schalter(): void
    {
        $this->artisan('time:demo')->assertFailed();
        config(['time.demo' => true]);
        $this->artisan('time:demo')->assertSuccessful();
        $this->assertSame(5, User::query()->count());
    }

    public function test_auskunft_enthaelt_nur_eigene_daten(): void
    {
        $user = $this->person();
        $this->workday($user, '2027-01-11');
        $this->workday($this->person(), '2027-01-11');
        $export = $this->signIn($user)->getJson('/api/v1/me/export')->assertOk();
        $this->assertCount(4, $export->json('bookings'));
        $this->assertStringNotContainsString('two_factor_secret', (string) $export->getContent());
    }

    public function test_jahresarbeitszeit(): void
    {
        $teacher = $this->person(group: EmploymentGroup::Teacher);
        $this->signIn($teacher)->postJson('/api/v1/me/annual-work-entries', ['worked_on' => '2027-01-11', 'category' => 'teaching', 'minutes' => 480])->assertConflict();
        $plan = $this->signIn($this->person(Role::Editor))->putJson('/api/v1/org/annual-plans', ['user_id' => $teacher->id, 'starts_on' => '2026-08-01', 'ends_on' => '2027-07-31', 'teaching_minutes' => 97440, 'school_minutes' => 3600, 'collaboration_minutes' => 3000, 'training_minutes' => 1800, 'carried_minutes' => 600])->assertOk();
        $this->signIn($teacher)->postJson('/api/v1/me/annual-work-entries', ['worked_on' => '2027-01-11', 'category' => 'teaching', 'minutes' => 480])->assertCreated();
        $this->getJson('/api/v1/me/annual-plans/'.$plan->json('id'))->assertOk()->assertJsonPath('actual_minutes', 480)->assertJsonPath('categories.0.actual_minutes', 480);
        $this->assertSame(0, $this->account($teacher)->day('2027-01-12')->targetMinutes);
    }

    public function test_konto_ausgetretener_verschwindet_nach_der_frist(): void
    {
        $this->at('2027-03-01 09:00');
        $gone = $this->person();
        $this->workday($gone, '2027-01-12');
        $this->supervisorOf($gone);
        $gone->forceFill(['disabled_at' => now()])->save();
        $this->at('2031-01-05 09:00');
        $this->artisan('time:loeschfristen', ['--ausfuehren' => true])->assertSuccessful();
        $this->assertNotNull(User::query()->find($gone->id));
        $this->at('2034-01-05 09:00');
        $this->artisan('time:loeschfristen', ['--ausfuehren' => true])->assertSuccessful();
        $this->assertNull(User::query()->find($gone->id));
        $this->assertSame(0, WorkSchedule::query()->where('user_id', $gone->id)->count());
    }

    public function test_schulverwaltung_sieht_keine_begruendung(): void
    {
        $this->at('2027-03-01 09:00');
        $user = $this->person();
        MonthClosing::query()->create(['user_id' => $user->id, 'month_on' => '2027-01-01', 'status' => 'returned', 'target_minutes' => 0, 'actual_minutes' => 0, 'absence_minutes' => 0, 'adjustment_minutes' => 0, 'carried_minutes' => 0, 'total_minutes' => 0, 'vacation_taken_tenths' => 0, 'vacation_remaining_tenths' => 0, 'submitted_at' => now(), 'decided_at' => now(), 'decision_note' => 'Bitte Dienstag prüfen']);
        $this->signIn(User::factory()->withTwoFactor()->create(['role' => 'editor']));
        $this->getJson('/api/v1/org/month-closings?month=2027-01')->assertOk()->assertJsonCount(1, 'data')->assertDontSee('Dienstag')->assertDontSee('absence_minutes');
        $this->get('/verwaltung/monate?monat=2027-01')->assertOk()->assertDontSee('Dienstag')->assertDontSee('absence_minutes');
    }
}
