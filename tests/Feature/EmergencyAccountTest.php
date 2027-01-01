<?php

namespace Tests\Feature;

use App\Auth\Accounts;
use App\Auth\SetupLink;
use App\Enums\Role;
use App\Models\User;
use EduKSX\Core\Access\EmergencyAccountSetup;
use EduKSX\Core\Auth\Totp;
use EduKSX\Core\Federation\EmergencyAccess;
use EduKSX\Core\Federation\EmergencyNoticeMail;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;

/** Zwei Notfallkonten (KONZEPT-ANMELDUNG NK1 bis NK6, #30). */
final class EmergencyAccountTest extends TimeTestCase
{
    /** @var array{login: string, password: string, secret: string} */
    private array $credentials;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        config(['eduksx.federation.emergency_contacts' => 'leitung@schule.example, betrieb@schule.example']);
        $this->withHeaders(['Accept' => 'text/html']);
    }

    private function emergency(int $number = 1): User
    {
        $this->credentials = EmergencyAccountSetup::credentials($number);
        // eingerichtet mit dem Code der vorherigen Periode, der jetzige ist noch frei
        $step = Totp::verify($this->credentials['secret'], Totp::code($this->credentials['secret'], time() - 30), null);
        EmergencyAccountSetup::store($number, $this->credentials, (int) $step, 'T-1');

        return (new Accounts)->emergencyAccount($number) ?? self::fail('Notfallkonto fehlt.');
    }

    private function signInWithCode(): void
    {
        $this->post('/anmelden', ['email' => $this->credentials['login'], 'password' => $this->credentials['password']])->assertRedirect('/anmelden/code');
        $this->post('/anmelden/code', ['code' => Totp::code($this->credentials['secret'])])->assertRedirect('/admin/system');
    }

    private function assertNotified(string $event, int $times = 2): void
    {
        Mail::assertQueued(fn (EmergencyNoticeMail $mail): bool => $mail->event === $event);
        $this->assertCount($times, Mail::queued(EmergencyNoticeMail::class, fn (EmergencyNoticeMail $mail): bool => $mail->event === $event));
    }

    public function test_befehl_kennt_die_konten_des_moduls(): void
    {
        $this->artisan('eduksx:notfallkonto status')->expectsOutputToContain('Notfallkonto 1: nicht eingerichtet')->assertFailed();
        $this->emergency(1);
        $this->emergency(2);
        $this->artisan('eduksx:notfallkonto status')->expectsOutputToContain('Notfallkonto 2: bereit')->assertSuccessful();
        $this->assertTrue(EmergencyAccess::ready(new Accounts));
    }

    public function test_anmeldung_wird_gemeldet_und_zeigt_nur_den_betriebsstand(): void
    {
        $user = $this->emergency();
        $this->assertNotified('created');
        $this->signInWithCode();
        $this->assertAuthenticatedAs($user);
        $this->assertNotified('login');
        $this->assertDatabaseHas('security_events', ['action' => 'breakglass.login']);

        $this->get('/admin/system')->assertOk();
        foreach (['/konto', '/verlauf', '/team', '/verwaltung/personen', '/verwaltung/monate', '/admin/benutzer', '/geraete/verbinden', '/anmelden/einrichten'] as $path) {
            $this->get($path)->assertForbidden();
        }
        $this->withHeaders(['Accept' => 'application/json']);
        $this->getJson('/api/v1/me/status')->assertForbidden();
        $this->putJson('/api/v1/me/push-subscription')->assertForbidden();
        $this->getJson('/api/v1/org/users')->assertForbidden();
        $this->putJson('/api/v1/org/imprint')->assertForbidden();
        $this->postJson('/api/v1/me/step-up', ['code' => '000000'])->assertForbidden();
        $this->putJson('/konto/passwort')->assertForbidden();
        $this->postJson('/anmelden/einrichten/passkey/optionen')->assertForbidden();
        $this->postJson('/konto/wiederherstellungscodes')->assertForbidden();
    }

    public function test_gestoertes_protokoll_haelt_anmeldung_und_meldung_nicht_auf(): void
    {
        $user = $this->emergency();
        $this->post('/anmelden', ['email' => $this->credentials['login'], 'password' => $this->credentials['password']])->assertRedirect('/anmelden/code');
        Schema::rename('security_events', 'security_events_weg');
        $this->post('/anmelden/code', ['code' => Totp::code($this->credentials['secret'])])->assertRedirect('/admin/system');
        $this->assertAuthenticatedAs($user);
        $this->assertNotified('login');
    }

    public function test_falscher_code_wird_einmal_je_stunde_gemeldet(): void
    {
        $this->emergency();
        $this->post('/anmelden', ['email' => $this->credentials['login'], 'password' => $this->credentials['password']]);
        $this->post('/anmelden/code', ['code' => '000000'])->assertSessionHasErrors('code');
        $this->post('/anmelden/code', ['code' => '000000'])->assertSessionHasErrors('code');
        $this->assertGuest();
        $this->assertNotified('code_failed');
    }

    public function test_konten_von_personen_loesen_keine_meldung_aus(): void
    {
        $this->post('/anmelden', ['email' => $this->person()->email, 'password' => 'nur-fuer-tests-passwort'])->assertRedirect('/stempeln');
        Mail::assertNothingOutgoing();
    }

    public function test_kein_anderer_weg_aendert_ein_notfallkonto(): void
    {
        $user = $this->emergency();
        $this->withHeaders(['Accept' => 'application/json']);
        $this->signIn($this->person(Role::Admin));
        $this->assertNotContains($user->id, array_column($this->getJson('/api/v1/org/users')->assertOk()->json('data'), 'id'));
        $path = "/api/v1/org/users/{$user->id}";
        $this->putJson($path, ['name' => 'X', 'email' => 'x@schule.example', 'role' => 'admin'])->assertNotFound();
        $this->putJson("{$path}/active", ['is_active' => false])->assertNotFound();
        $this->postJson("{$path}/setup-link")->assertNotFound();
        $this->deleteJson("{$path}/two-factor")->assertNotFound();
        $this->get(SetupLink::for($user))->assertForbidden();
        $this->get("/verwaltung/personen/{$user->id}")->assertNotFound();
        $this->artisan('time:zweiten-faktor-zuruecksetzen', ['email' => $user->email, '--force' => true])->assertFailed();
        $this->artisan('time:admin-anlegen', ['email' => $user->email, 'name' => 'X'])->assertFailed();
        $this->assertTrue($user->fresh()?->hasTotp());
    }

    public function test_zuruecksetzen_sperren_und_entfernen(): void
    {
        $user = $this->emergency();
        $before = $this->credentials;
        $this->signInWithCode();
        DB::table('sessions')->insert(['id' => 'offen', 'user_id' => $user->id, 'payload' => '', 'last_activity' => now()->getTimestamp()]);

        $this->assertSame($user->id, $this->emergency()->id);
        $this->assertDatabaseMissing('sessions', ['id' => 'offen']);
        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $this->post('/anmelden', ['email' => $before['login'], 'password' => $before['password']])->assertSessionHasErrors('email');

        $this->artisan('eduksx:notfallkonto sperren 1 --auftrag=T-2 --kuerzel=ab')->assertSuccessful();
        $this->post('/anmelden', ['email' => $this->credentials['login'], 'password' => $this->credentials['password']])->assertSessionHasErrors('email');
        $this->assertNotified('locked');

        $this->artisan('eduksx:notfallkonto entfernen 1 --auftrag=T-3 --kuerzel=ab')->expectsConfirmation('Notfallkonto 1 endgültig entfernen?', 'yes')->assertSuccessful();
        $this->assertDatabaseMissing('users', ['id' => $user->id]);
    }

    public function test_systemseite_zeigt_stand_und_fehlenden_mailserver(): void
    {
        config(['mail.default' => 'log']);
        $this->signIn($this->person(Role::Admin));
        $this->get('/admin/system')->assertOk()->assertInertia(fn ($page) => $page->component('admin/system')
            ->where('emergencyAccounts.0.status', 'ok')->where('emergencyAccounts.1.status', 'warning')
            ->where('emergencyAccounts.2.text', fn (string $text): bool => str_contains($text, 'EDUKSX_ACCOUNT_CONTACT'))->missing('emergencyAccounts.3'));

        DB::table('jobs')->insert(['queue' => 'default', 'payload' => '{}', 'attempts' => 0, 'available_at' => 0, 'created_at' => now()->subMinutes(11)->getTimestamp()]);
        $this->get('/admin/system')->assertInertia(fn ($page) => $page->where('emergencyAccounts.2.status', 'warning'));
    }
}
