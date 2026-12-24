<?php

namespace Tests\Feature;

use App\Models\BalanceAdjustment;
use App\Models\MonthClosing;
use App\Models\SupervisorAssignment;
use App\Time\LocalTime;
use Illuminate\Support\Str;

final class MonthClosingTest extends TimeTestCase
{
    public function test_monat_einreichen_visieren_und_sperren(): void
    {
        $user = $this->person();
        $supervisor = $this->supervisorOf($user);
        BalanceAdjustment::query()->create(['user_id' => $user->id, 'effective_on' => '2027-01-01', 'adjustment_kind' => 'opening', 'minutes' => 120, 'reason' => 'Vortrag']);
        foreach (LocalTime::range('2027-01-01', '2027-01-31') as $date) {
            if (LocalTime::weekday($date) <= 5 && $date !== '2027-01-01') {
                $this->workday($user, $date, until: '16:34');   // 10 Minuten über dem Soll
            }
        }
        $this->at('2027-01-20 10:00');
        $this->signIn($user)->postJson('/api/v1/me/month-closings/2027-01/submission')->assertStatus(409);   // Monat läuft noch
        $this->at('2027-02-01 10:00');
        $this->signIn($user);
        $this->getJson('/api/v1/me/month-closings/2027-01')->assertOk()->assertJsonPath('status', 'open')->assertJsonPath('balance_minutes', 200)->assertJsonPath('total_minutes', 320);
        $response = $this->postJson('/api/v1/me/month-closings/2027-01/submission')->assertCreated()->assertJsonPath('total_minutes', 320);
        $this->postJson('/api/v1/me/month-closings/2027-01/submission')->assertConflict();

        // gesperrt: weder Korrektur noch Buchung
        $this->postJson('/api/v1/me/booking-corrections', ['work_on' => '2027-01-29', 'reason' => 'zu spät', 'proposed_bookings' => []])->assertConflict()->assertJsonPath('code', 'month_locked');
        $this->postJson('/api/v1/me/bookings', ['sent_at' => now()->toIso8601ZuluString(), 'id' => (string) Str::uuid7(), 'booking_kind' => 'clock_in', 'booked_at' => '2027-01-31T10:00:00Z'])->assertConflict();

        $etag = (string) $response->headers->get('ETag');
        $url = '/api/v1/org/team/month-closings/'.$response->json('id');
        $this->signIn($supervisor)->postJson($url.'/approval')->assertStatus(428);
        $this->withHeader('If-Match', '"99"')->postJson($url.'/approval')->assertStatus(412);
        $this->withHeader('If-Match', $etag)->postJson($url.'/approval')->assertOk()->assertJsonPath('status', 'approved');
        $this->assertDatabaseHas('outbox_events', ['type' => 'time.month_closing.changed']);
        // der Saldo läuft vom visierten Monat weiter
        $this->assertSame(320, $this->account($user)->balanceAt('2027-01-31'));
    }

    public function test_zurueckgewiesener_monat_ist_wieder_offen(): void
    {
        $user = $this->person(from: '2026-12-01');
        $supervisor = $this->supervisorOf($user);
        $this->signIn($user);
        $response = $this->postJson('/api/v1/me/month-closings/2026-12/submission')->assertCreated();
        $this->signIn($supervisor)->withHeader('If-Match', (string) $response->headers->get('ETag'))
            ->postJson('/api/v1/org/team/month-closings/'.$response->json('id').'/return', ['note' => 'Bitte den 14. prüfen'])->assertOk()->assertJsonPath('status', 'returned');
        $this->signIn($user)->postJson('/api/v1/me/month-closings/2026-12/submission')->assertCreated()->assertJsonPath('status', 'submitted');
        $this->assertSame(1, MonthClosing::query()->count());
    }

    public function test_offene_antraege_und_unvollstaendige_tage_verhindern_das_einreichen(): void
    {
        $user = $this->person(from: '2026-12-01');
        $this->at('2026-12-30 08:00');
        $this->signIn($user)->postJson('/api/v1/me/bookings', ['sent_at' => now()->toIso8601ZuluString(), 'id' => (string) Str::uuid7(), 'booking_kind' => 'clock_in', 'booked_at' => '2026-12-30T07:00:00Z'])->assertCreated();
        $this->at('2027-01-02 08:00');
        $this->signIn($user)->postJson('/api/v1/me/month-closings/2026-12/submission')->assertConflict();
    }

    public function test_reihenfolge_der_monate(): void
    {
        $user = $this->person(from: '2026-11-01');
        $this->signIn($user)->postJson('/api/v1/me/month-closings/2026-12/submission')->assertConflict();
        $this->postJson('/api/v1/me/month-closings/2026-11/submission')->assertCreated();
        $this->postJson('/api/v1/me/month-closings/2026-12/submission')->assertCreated();
    }

    public function test_vorgesetzte_sehen_keine_monate_vor_ihrer_zuordnung(): void
    {
        $this->at('2027-03-10 09:00');
        $user = $this->person();
        $lead = $this->supervisorOf($user);
        SupervisorAssignment::query()->update(['valid_from' => '2027-03-05']);
        $this->signIn($lead);
        $this->get("/team/{$user->id}/2027-03")->assertOk();
        $this->get("/team/{$user->id}/2027-02")->assertNotFound();
        $closing = MonthClosing::query()->create(['user_id' => $user->id, 'month_on' => '2027-02-01', 'status' => 'approved', 'target_minutes' => 0, 'actual_minutes' => 0, 'absence_minutes' => 0, 'adjustment_minutes' => 0, 'carried_minutes' => 0, 'total_minutes' => 0, 'vacation_taken_tenths' => 0, 'vacation_remaining_tenths' => 0, 'submitted_at' => now(), 'decided_at' => now()]);
        $this->getJson('/api/v1/org/team/month-closings')->assertOk()->assertJsonCount(0, 'data');
        // ein offener Monat gehört zum Entscheid, auch wenn die Zuständigkeit gewechselt hat
        $closing->update(['status' => 'submitted', 'decided_at' => null]);
        $this->getJson('/api/v1/org/team/month-closings')->assertJsonCount(1, 'data');
        $this->get("/team/{$user->id}/2027-02")->assertOk();
    }
}
