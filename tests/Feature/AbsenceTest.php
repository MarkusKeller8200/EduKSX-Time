<?php

namespace Tests\Feature;

use App\Models\Absence;
use App\Models\AbsenceType;
use App\Models\VacationEntitlement;
use Illuminate\Testing\TestResponse;

final class AbsenceTest extends TimeTestCase
{
    /** @param  array<string, mixed>  $extra */
    private function request(string $type, string $from, string $until, array $extra = []): TestResponse
    {
        return $this->postJson('/api/v1/me/absences', ['absence_type_id' => AbsenceType::query()->where('type_key', $type)->value('id'), 'valid_from' => $from, 'valid_until' => $until, ...$extra]);
    }

    public function test_ferien_wirken_erst_nach_der_bewilligung(): void
    {
        $user = $this->person();
        $supervisor = $this->supervisorOf($user);
        VacationEntitlement::query()->create(['user_id' => $user->id, 'entitlement_year' => 2027, 'entitlement_tenths' => 250]);
        $this->signIn($user);
        // Freitag bis Montag: zwei Arbeitstage
        $response = $this->request('ferien', '2027-01-22', '2027-01-25')->assertCreated()->assertJsonPath('status', 'requested');
        $this->assertSame(0, $this->account($user)->day('2027-01-22')->absenceMinutes);

        $this->signIn($supervisor)->withHeader('If-Match', (string) $response->headers->get('ETag'))
            ->postJson('/api/v1/org/team/absences/'.$response->json('id').'/decision', ['approve' => true])->assertOk()->assertJsonPath('status', 'approved');
        $this->assertSame(504, $this->account($user)->day('2027-01-22')->absenceMinutes);
        $this->assertSame(0, $this->account($user)->day('2027-01-23')->absenceMinutes);
        $vacation = $this->account($user)->vacation(2027)->toArray();
        $this->assertEquals([25, 2, 23], [$vacation['entitlement_days'], $vacation['planned_days'], $vacation['remaining_days']]);
    }

    public function test_krankheit_gilt_sofort_und_halber_tag_zaehlt_halb(): void
    {
        $user = $this->person();
        $this->signIn($user);
        $this->request('krankheit', '2027-01-12', '2027-01-12', ['half_day' => 'morning'])->assertCreated()->assertJsonPath('status', 'recorded');
        $this->assertSame(252, $this->account($user)->day('2027-01-12')->absenceMinutes);
    }

    public function test_ueberschneidung_und_falsche_angaben(): void
    {
        $this->signIn($this->person());
        $this->request('ferien', '2027-02-01', '2027-02-05')->assertCreated();
        $this->request('krankheit', '2027-02-05', '2027-02-06')->assertConflict();
        $this->request('ferien', '2027-03-05', '2027-03-01')->assertUnprocessable()->assertJsonStructure(['errors']);
        $this->request('ferien', '2027-03-01', '2027-03-02', ['half_day' => 'morning'])->assertUnprocessable();
    }

    public function test_antrag_zurueckziehen_nur_der_eigene(): void
    {
        $user = $this->person();
        $this->signIn($user);
        $id = $this->request('ferien', '2027-02-01', '2027-02-05')->json('id');
        $this->signIn($this->person())->deleteJson("/api/v1/me/absences/{$id}")->assertNotFound();
        $this->signIn($user)->deleteJson("/api/v1/me/absences/{$id}")->assertNoContent();
        $this->assertSame('cancelled', Absence::query()->findOrFail($id)->status->value);
    }

    public function test_feiertag_senkt_soll_und_braucht_keine_ferien(): void
    {
        $user = $this->person();
        $this->assertSame(0, $this->account($user)->day('2027-01-01')->targetMinutes);
        $this->assertSame('Neujahrstag', $this->account($user)->day('2027-01-01')->calendarName);
    }
}
