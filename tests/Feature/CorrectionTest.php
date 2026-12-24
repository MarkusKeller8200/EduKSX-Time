<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\BookingType;

final class CorrectionTest extends TimeTestCase
{
    /**
     * @param  array<string, string>  $times
     * @return array<string, mixed>
     */
    private function body(array $times): array
    {
        $type = BookingType::query()->value('id');

        return ['work_on' => '2027-01-11', 'reason' => 'Gehen war falsch', 'proposed_bookings' => array_map(fn (string $kind, string $at): array => ['booking_kind' => $kind, 'booked_at' => $at, 'booking_type_id' => $type], array_keys($times), $times)];
    }

    public function test_korrektur_wirkt_erst_nach_der_bestaetigung_und_behaelt_die_alten_buchungen(): void
    {
        $user = $this->person();
        $supervisor = $this->supervisorOf($user);
        $this->workday($user, '2027-01-11');
        $this->signIn($user);
        $response = $this->postJson('/api/v1/me/booking-corrections', $this->body(['clock_in' => '2027-01-11T06:30:00Z', 'clock_out' => '2027-01-11T10:30:00Z']))->assertCreated();
        $this->assertSame(504, $this->account($user)->day('2027-01-11')->actualMinutes());

        $this->signIn($supervisor)->withHeader('If-Match', (string) $response->headers->get('ETag'))
            ->postJson('/api/v1/org/team/booking-corrections/'.$response->json('id').'/decision', ['approve' => true])->assertOk();
        $this->assertSame(240, $this->account($user)->day('2027-01-11')->actualMinutes());
        // alte Buchungen bleiben storniert erhalten (TIM-NF-02); unverändertes Kommen bleibt bestehen
        $this->assertSame(3, Booking::query()->where('cancel_reason', 'corrected')->count());
    }

    public function test_ablehnen_braucht_eine_begruendung(): void
    {
        $user = $this->person();
        $supervisor = $this->supervisorOf($user);
        $this->signIn($user);
        $response = $this->postJson('/api/v1/me/booking-corrections', $this->body(['clock_in' => '2027-01-11T06:30:00Z', 'clock_out' => '2027-01-11T10:30:00Z']));
        $url = '/api/v1/org/team/booking-corrections/'.$response->json('id').'/decision';
        $this->signIn($supervisor)->withHeader('If-Match', (string) $response->headers->get('ETag'))->postJson($url, ['approve' => false])->assertUnprocessable();
        $this->postJson($url, ['approve' => false, 'note' => 'Bitte Zeiten prüfen'])->assertOk()->assertJsonPath('status', 'rejected');
        $this->assertSame(0, Booking::query()->count());
    }

    public function test_ungueltige_folge_und_doppelter_antrag(): void
    {
        $this->signIn($this->person());
        $this->postJson('/api/v1/me/booking-corrections', $this->body(['clock_out' => '2027-01-11T06:30:00Z']))->assertUnprocessable();
        $valid = $this->body(['clock_in' => '2027-01-11T06:30:00Z', 'clock_out' => '2027-01-11T10:30:00Z']);
        $this->postJson('/api/v1/me/booking-corrections', $valid)->assertCreated();
        $this->postJson('/api/v1/me/booking-corrections', $valid)->assertConflict()->assertJsonPath('code', 'correction_pending');
    }

    public function test_eigener_antrag_laesst_sich_nicht_selbst_bestaetigen(): void
    {
        $member = $this->person();
        $supervisor = $this->supervisorOf($member);
        $this->signIn($supervisor);
        $response = $this->postJson('/api/v1/me/booking-corrections', $this->body(['clock_in' => '2027-01-11T06:30:00Z', 'clock_out' => '2027-01-11T10:30:00Z']))->assertCreated();
        $this->withHeader('If-Match', (string) $response->headers->get('ETag'))->postJson('/api/v1/org/team/booking-corrections/'.$response->json('id').'/decision', ['approve' => true])->assertNotFound();
    }
}
