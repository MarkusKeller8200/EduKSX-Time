<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\BalanceAdjustment;
use App\Models\VacationEntitlement;
use Illuminate\Testing\TestResponse;

/** Saldo und Ferien aus der bisherigen Zeiterfassung (TI6, Issue #16). */
final class OpeningImportTest extends TimeTestCase
{
    private const HEAD = 'E-Mail;Stichtag;Saldo;Ferienanspruch;Ferienvortrag';

    /** @param  list<string>  $lines */
    private function send(array $lines, bool $isConfirmed = false): TestResponse
    {
        return $this->postJson('/api/v1/org/opening-imports', ['csv' => implode("\r\n", $lines), 'is_confirmed' => $isConfirmed]);
    }

    public function test_vorschau_speichert_nichts_und_uebernahme_alles(): void
    {
        [$first, $second] = [$this->person(), $this->person()];
        $lines = ["\u{FEFF}".self::HEAD, strtoupper($first->email).';01.01.2027;-3:15;25;2.5', '', "{$second->email};2027-01-01;12,5;20;"];
        $this->signIn($this->person(Role::Editor));
        $this->send($lines)->assertOk()->assertJsonPath('rows.0.minutes', -195)->assertJsonPath('rows.0.name', $first->name)
            ->assertJsonPath('rows.1.line', 4)->assertJsonPath('rows.1.minutes', 750)->assertJsonPath('rows.1.errors', []);
        $this->assertSame(0, BalanceAdjustment::query()->count());

        $this->send($lines, true)->assertOk()->assertJsonPath('saved_count', 2);
        $this->assertSame(-195, BalanceAdjustment::query()->where('user_id', $first->id)->value('minutes'));
        $entitlement = VacationEntitlement::query()->where('user_id', $first->id)->where('entitlement_year', 2027)->firstOrFail();
        $this->assertSame([250, 25], [$entitlement->entitlement_tenths, $entitlement->carried_over_tenths]);

        // ein zweites Mal geht nicht
        $this->send($lines, true)->assertStatus(409)->assertJsonPath('code', 'import_has_errors');
        $this->assertSame(2, BalanceAdjustment::query()->count());
    }

    public function test_fehler_je_zeile(): void
    {
        $user = $this->person();
        $this->signIn($this->person(Role::Editor));
        $lines = [self::HEAD, "{$user->email};01.01.2027;1:00;25;0", 'niemand@schule.example;31.02.2027;viel;25.3;x', "{$user->email};01.01.2027;1:00;25;0"];
        $rows = $this->send($lines)->assertOk()->json('rows');
        $this->assertSame([0, 5, 1], array_map(fn (array $row): int => count($row['errors']), $rows));
        $this->send($lines, true)->assertStatus(409);
        $this->assertSame(0, BalanceAdjustment::query()->count());
        $this->send(['Name;Saldo', 'x;1'])->assertStatus(422)->assertJsonValidationErrors('csv');
        $this->send([self::HEAD])->assertStatus(422);
    }

    public function test_nur_die_schulverwaltung(): void
    {
        $this->signIn($this->person());
        $this->send([self::HEAD])->assertForbidden();
    }
}
