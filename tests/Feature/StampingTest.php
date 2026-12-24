<?php

namespace Tests\Feature;

use App\Models\Absence;
use App\Models\AbsenceType;
use App\Models\Booking;
use App\Models\BookingType;
use Illuminate\Support\Str;

final class StampingTest extends TimeTestCase
{
    public function test_beispiel_des_konzepts(): void
    {
        $user = $this->person();
        $this->signIn($user);
        $this->stamp('clock_in', '2027-01-12 07:30')->assertCreated()->assertJsonPath('status.state', 'in');
        $this->stamp('break_start', '2027-01-12 12:00')->assertCreated()->assertJsonPath('status.state', 'on_break');
        $this->stamp('break_end', '2027-01-12 12:10')->assertCreated();
        $this->stamp('clock_out', '2027-01-12 17:00')->assertCreated()
            ->assertJsonPath('status.state', 'out')
            ->assertJsonPath('status.today.present_minutes', 560)
            ->assertJsonPath('status.today.stamped_break_minutes', 10)
            ->assertJsonPath('status.today.legal_break_minutes', 20)
            ->assertJsonPath('status.today.actual_minutes', 540)
            ->assertJsonPath('status.today.target_minutes', 504)
            ->assertJsonPath('status.today.balance_minutes', 36);
    }

    public function test_dieselbe_buchung_zweimal_zaehlt_einmal(): void
    {
        $this->signIn($this->person());
        $id = (string) Str::uuid7();
        $this->stamp('clock_in', '2027-01-12 07:30', $id)->assertCreated();
        $this->stamp('clock_in', '2027-01-12 07:30', $id)->assertOk();
        $this->assertSame(1, Booking::query()->count());
    }

    public function test_kennung_einer_anderen_person_wird_abgelehnt(): void
    {
        $id = (string) Str::uuid7();
        $this->signIn($this->person());
        $this->stamp('clock_in', '2027-01-12 07:30', $id)->assertCreated();
        $this->signIn($this->person());
        $this->stamp('clock_in', '2027-01-12 07:31', $id)->assertConflict()->assertJsonPath('code', 'booking_id_conflict');
    }

    public function test_falsche_reihenfolge(): void
    {
        $this->signIn($this->person());
        $this->stamp('clock_out', '2027-01-12 07:30')->assertConflict()->assertJsonPath('code', 'invalid_sequence')->assertHeader('Content-Type', 'application/problem+json');
        $this->stamp('clock_in', '2027-01-12 07:31')->assertCreated();
        $this->stamp('clock_in', '2027-01-12 07:32')->assertConflict();
    }

    public function test_rueckgaengig_nur_innerhalb_der_frist_und_nur_die_letzte(): void
    {
        $this->signIn($this->person());
        $first = $this->stamp('clock_in', '2027-01-12 07:30')->json('booking.id');
        $second = $this->stamp('break_start', '2027-01-12 07:31')->json('booking.id');
        $this->postJson("/api/v1/me/bookings/{$first}/cancellation")->assertConflict();
        $this->postJson("/api/v1/me/bookings/{$second}/cancellation")->assertOk()->assertJsonPath('status.state', 'in');
        $this->at('2027-01-12 07:40');
        $this->postJson("/api/v1/me/bookings/{$first}/cancellation")->assertConflict()->assertJsonPath('code', 'undo_expired');
        $this->assertSame(2, Booking::query()->count());   // Storno löscht nichts (TIM-NF-02)
    }

    public function test_warteschlange_uebertraegt_jede_buchung_einmal(): void
    {
        $user = $this->person();
        $this->signIn($user);
        $this->at('2027-01-13 09:00');
        $ids = array_map(fn (): string => (string) Str::uuid7(), range(1, 5));
        $payload = [
            'sent_at' => '2027-01-13T08:00:00Z',
            // absichtlich nicht in zeitlicher Reihenfolge
            'bookings' => [
                ['id' => $ids[3], 'booking_kind' => 'clock_out', 'booked_at' => '2027-01-12T15:30:00Z'],
                ['id' => $ids[0], 'booking_kind' => 'clock_in', 'booked_at' => '2027-01-12T06:30:00Z'],
                ['id' => $ids[1], 'booking_kind' => 'break_start', 'booked_at' => '2027-01-12T11:00:00Z'],
                ['id' => $ids[2], 'booking_kind' => 'break_end', 'booked_at' => '2027-01-12T11:45:00Z'],
                ['id' => $ids[4], 'booking_kind' => 'break_end', 'booked_at' => '2027-01-12T17:00:00Z'],
            ],
            'cancellations' => [],
        ];
        $this->postJson('/api/v1/me/bookings/batch', $payload)->assertOk()
            ->assertJsonPath('bookings.0.result', 'created')->assertJsonPath('bookings.3.result', 'created')
            ->assertJsonPath('bookings.4.result', 'rejected')->assertJsonPath('bookings.4.code', 'invalid_sequence');
        $this->postJson('/api/v1/me/bookings/batch', $payload)->assertOk()->assertJsonPath('bookings.0.result', 'duplicate');
        $this->assertSame(4, Booking::query()->where('is_offline', true)->count());
        $this->assertSame(495, $this->account($user)->day('2027-01-12')->actualMinutes());
    }

    public function test_offline_rueckgaengig_gemacht(): void
    {
        $this->signIn($this->person());
        $this->at('2027-01-12 12:00');
        $id = (string) Str::uuid7();
        $this->postJson('/api/v1/me/bookings/batch', ['sent_at' => '2027-01-12T11:00:00Z', 'bookings' => [['id' => $id, 'booking_kind' => 'clock_in', 'booked_at' => '2027-01-12T06:30:00Z', 'cancelled_at' => '2027-01-12T06:30:40Z']], 'cancellations' => []])
            ->assertOk()->assertJsonPath('bookings.0.result', 'created')->assertJsonPath('status.state', 'out');
    }

    public function test_abweichende_uhr_wird_markiert(): void
    {
        $this->signIn($this->person());
        $this->at('2027-01-12 08:00');
        $this->postJson('/api/v1/me/bookings', ['id' => (string) Str::uuid7(), 'booking_kind' => 'clock_in', 'booked_at' => '2027-01-12T06:48:00Z', 'sent_at' => '2027-01-12T06:48:00Z'])->assertCreated()->assertJsonPath('booking.is_clock_deviant', true);
    }

    public function test_zukunft_und_zu_alt(): void
    {
        $this->signIn($this->person());
        foreach (['2027-01-12T09:00:00Z' => 'booking_in_future', '2026-12-20T09:00:00Z' => 'booking_too_old'] as $at => $code) {
            $this->postJson('/api/v1/me/bookings', ['sent_at' => now()->toIso8601ZuluString(), 'id' => (string) Str::uuid7(), 'booking_kind' => 'clock_in', 'booked_at' => $at])->assertUnprocessable()->assertJsonPath('code', $code);
        }
    }

    public function test_vergessenes_gehen_am_naechsten_tag_nachtragen(): void
    {
        $user = $this->person();
        $this->signIn($user);
        $this->stamp('clock_in', '2027-01-11 07:30')->assertCreated();
        $this->at('2027-01-12 07:20');
        $this->signIn($user);
        $this->getJson('/api/v1/me/status')->assertOk()->assertJsonPath('state', 'forgotten')->assertJsonPath('forgotten_since', '2027-01-11');
        $body = fn (string $at): array => ['id' => (string) Str::uuid7(), 'booked_at' => $at];
        $this->postJson('/api/v1/me/bookings/clock-out-backdate', $body('2027-01-11T06:00:00Z'))->assertUnprocessable();
        $this->postJson('/api/v1/me/bookings/clock-out-backdate', $body('2027-01-11T10:30:00Z'))->assertCreated()->assertJsonPath('booking.origin', 'backdated')->assertJsonPath('status.state', 'out');
        $this->assertSame(240, $this->account($user)->day('2027-01-11')->actualMinutes());
    }

    public function test_ueber_mitternacht_gehoert_zum_tag_des_kommens(): void
    {
        $user = $this->person();
        $this->signIn($user);
        $this->stamp('clock_in', '2027-01-11 20:00')->assertCreated();
        $this->stamp('clock_out', '2027-01-12 00:30')->assertCreated()->assertJsonPath('booking.work_on', '2027-01-11');
        $this->assertSame(270, $this->account($user)->day('2027-01-11')->actualMinutes());
    }

    public function test_sommerzeit_und_winterzeit(): void
    {
        $user = $this->person(from: '2027-01-01');
        $this->signIn($user);
        $this->stamp('clock_in', '2027-03-28 01:00')->assertCreated();
        $this->stamp('clock_out', '2027-03-28 05:00')->assertCreated();
        $this->assertSame(180, $this->account($user)->day('2027-03-28')->actualMinutes());
        $this->at('2027-10-31 01:00');
        $this->signIn($user);
        $this->stamp('clock_in', '2027-10-31 01:00')->assertCreated();
        $this->stamp('clock_out', '2027-10-31 05:00')->assertCreated();
        $this->assertSame(300, $this->account($user)->day('2027-10-31')->actualMinutes());
    }

    public function test_buchungsart_gilt_bis_zum_gehen(): void
    {
        $this->signIn($this->person());
        $home = BookingType::query()->where('type_key', 'homeoffice')->value('id');
        $this->at('2027-01-12 08:00');
        $this->postJson('/api/v1/me/bookings', ['sent_at' => now()->toIso8601ZuluString(), 'id' => (string) Str::uuid7(), 'booking_kind' => 'clock_in', 'booked_at' => '2027-01-12T07:00:00Z', 'booking_type_id' => $home])->assertCreated();
        $this->stamp('break_start', '2027-01-12 09:00')->assertJsonPath('booking.booking_type_id', $home);
    }

    public function test_ohne_kopfzeile_oder_von_fremder_seite_abgelehnt(): void
    {
        $this->signIn($this->person());
        $body = ['id' => (string) Str::uuid7(), 'booking_kind' => 'clock_in', 'booked_at' => '2027-01-12T07:00:00Z'];
        $this->withHeader('X-EduKSX-App', 'andere')->postJson('/api/v1/me/bookings', $body)->assertForbidden();
        $this->withHeaders(['X-EduKSX-App' => 'time', 'Origin' => 'https://fremd.example'])->postJson('/api/v1/me/bookings', $body)->assertForbidden();
        $this->assertSame(0, Booking::query()->count());
    }

    public function test_alte_zeit_als_frische_buchung_ist_gekennzeichnet(): void
    {
        $this->signIn($this->person());
        $this->at('2027-01-14 09:00');
        $data = ['id' => (string) Str::uuid7(), 'booking_kind' => 'clock_in', 'booked_at' => '2027-01-12T07:00:00Z'];
        $this->postJson('/api/v1/me/bookings', $data)->assertUnprocessable();
        $this->postJson('/api/v1/me/bookings', [...$data, 'sent_at' => '2027-01-14T08:00:00Z'])->assertCreated()->assertJsonPath('booking.is_offline', true);
    }

    public function test_stand_nennt_keinen_grund_der_abwesenheit(): void
    {
        $this->at('2027-01-12 09:00');
        $user = $this->person();
        $this->signIn($user);
        Absence::query()->create(['user_id' => $user->id, 'absence_type_id' => AbsenceType::query()->where('type_key', 'krankheit')->value('id'), 'valid_from' => '2027-01-12', 'valid_until' => '2027-01-12', 'status' => 'recorded']);
        $this->getJson('/api/v1/me/status')->assertOk()->assertJsonPath('today.absences', [])->assertDontSee('Krankheit');
        $this->getJson('/api/v1/me/days/2027-01-12')->assertSee('Krankheit');
    }
}
