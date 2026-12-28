<?php

namespace Tests\Feature;

use App\Auth\SetupLink;
use App\Enums\Role;
use App\Models\DeviceSession;
use App\Models\User;
use Carbon\CarbonImmutable;
use EduKSX\Core\Auth\Totp;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

final class LoginTest extends TimeTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withHeaders(['Accept' => 'text/html']);
    }

    private function code(): string
    {
        return Totp::code('JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP');
    }

    private function login(User $user, string $password = 'nur-fuer-tests-passwort'): TestResponse
    {
        return $this->post('/anmelden', ['email' => $user->email, 'password' => $password]);
    }

    public function test_mitarbeitende_melden_sich_mit_passwort_an(): void
    {
        $user = $this->person();
        $this->login($user, 'falsch-falsch-falsch')->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->login($user)->assertRedirect('/stempeln');
        $this->assertAuthenticatedAs($user);
    }

    public function test_zu_viele_versuche(): void
    {
        $user = $this->person();
        for ($i = 0; $i < 6; $i++) {
            $this->login($user, 'falsch-falsch-falsch');
        }
        $this->login($user)->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_verwaltung_braucht_den_zweiten_faktor(): void
    {
        $user = $this->person(Role::Editor);
        $this->login($user)->assertRedirect('/anmelden/code');
        $this->assertGuest();
        $this->post('/anmelden/code', ['code' => '000000'])->assertSessionHasErrors('code');
        $code = $this->code();
        $this->post('/anmelden/code', ['code' => $code])->assertRedirect('/stempeln');
        $this->get('/verwaltung/personen')->assertOk();
        // derselbe Code gilt kein zweites Mal
        $this->post('/abmelden');
        $this->login($user);
        $this->post('/anmelden/code', ['code' => $code])->assertSessionHasErrors('code');
    }

    public function test_zweiter_faktor_wird_bei_der_ersten_anmeldung_eingerichtet(): void
    {
        $user = User::factory()->role(Role::Admin)->create();
        // das Passwort allein richtet nichts ein und öffnet nur die eigenen Zeiten
        $this->login($user)->assertRedirect('/konto');
        $this->get('/anmelden/einrichten')->assertRedirect('/konto');
        $this->get('/admin/benutzer')->assertForbidden();
        $this->get(SetupLink::forSecondFactor($user))->assertRedirect('/anmelden');
        $this->assertGuest();
        $this->login($user)->assertRedirect('/anmelden/einrichten');
        $secret = str_replace(' ', '', (string) $this->get('/anmelden/einrichten')->assertOk()->viewData('page')['props']['secret']);
        $this->assertNull($user->fresh()?->two_factor_secret);   // bis zur Bestätigung nur in der Sitzung
        $this->post('/anmelden/einrichten', ['code' => Totp::code($secret)])->assertRedirect('/anmelden/wiederherstellung');
        $this->get('/anmelden/wiederherstellung')->assertOk();
        $this->get('/anmelden/wiederherstellung')->assertRedirect('/stempeln');   // nur einmal sichtbar
        $this->get('/admin/benutzer')->assertOk();
    }

    public function test_einrichtungslink_gilt_nur_einmal(): void
    {
        $user = $this->person();
        $link = SetupLink::for($user);
        $this->get($link)->assertOk();
        $this->post($link, ['password' => 'kurz', 'password_confirmation' => 'kurz'])->assertSessionHasErrors('password');
        $new = 'Ein-langes-Muster-Passwort-27';
        $this->post($link, ['password' => $new, 'password_confirmation' => $new])->assertRedirect('/anmelden/einrichten');
        $this->assertGuest();
        $this->get('/anmelden/einrichten')->assertOk();
        $this->get($link)->assertForbidden();
        $this->login($user, $new)->assertRedirect('/stempeln');
    }

    public function test_weiterleitung_nur_auf_eigene_seiten(): void
    {
        $user = $this->person();
        $this->get('/anmelden?ziel=//fremd.example');
        $this->login($user)->assertRedirect('/stempeln');
        $this->post('/abmelden');
        $this->get('/anmelden?ziel=/geraete/verbinden');
        $this->login($user)->assertRedirect('/geraete/verbinden');
    }

    public function test_geraetesitzung_oeffnet_nur_das_stempeln(): void
    {
        $user = $this->person();
        $this->login($user);
        $response = $this->post('/geraete/verbinden', ['installation_id' => (string) Str::uuid7(), 'label' => 'Mein Handy'])->assertRedirect('/stempeln');
        $token = $response->getCookie('eduksx_time_device', false)?->getValue();
        $this->assertSame(64, strlen((string) $token));
        $this->assertSame(hash('sha256', (string) $token), DeviceSession::query()->value('token_hash'));
        $this->post('/abmelden');
        $this->app['auth']->forgetGuards();

        $this->withUnencryptedCookie('eduksx_time_device', (string) $token)->withCredentials()->withHeaders(['Accept' => 'application/json']);
        $this->getJson('/api/v1/me/status')->assertOk()->assertJsonPath('via_device', true)->assertDontSee($user->name);
        $this->stamp('clock_in', '2027-01-12 09:00')->assertCreated()->assertJsonPath('booking.origin', 'app');
        $this->getJson('/api/v1/me/days/2027-01-12')->assertOk();
        $this->getJson('/api/v1/me/days/2027-01-11')->assertForbidden()->assertJsonPath('code', 'login_required');
        foreach (['/api/v1/me/history', '/api/v1/me/bookings', '/api/v1/me/absences', '/api/v1/org/users'] as $path) {
            $this->getJson($path)->assertUnauthorized();
        }

        DeviceSession::query()->withoutGlobalScopes()->firstOrFail()->update(['revoked_at' => now()]);
        $this->getJson('/api/v1/me/status')->assertUnauthorized();
    }

    public function test_geraetesitzung_endet_spaetestens_nach_zwoelf_monaten(): void
    {
        $this->at('2027-01-12 08:00');
        $this->login($this->person());
        $token = (string) $this->post('/geraete/verbinden', ['installation_id' => (string) Str::uuid7(), 'label' => 'Mein Handy'])->getCookie('eduksx_time_device', false)?->getValue();
        $this->post('/abmelden');
        $this->withUnencryptedCookie('eduksx_time_device', $token)->withCredentials()->withHeaders(['Accept' => 'application/json']);
        foreach (['2027-03-30', '2027-06-15', '2027-09-01', '2027-11-15'] as $date) {
            $this->app['auth']->forgetGuards();
            $this->at("{$date} 08:00");
            $response = $this->getJson('/api/v1/me/status')->assertOk()->assertJsonPath('via_device', true);
        }
        // regelmässige Benutzung verlängert nur bis zur Höchstdauer (AN19), im Cookie und auf dem Server
        $limit = CarbonImmutable::parse('2028-01-12 08:00', 'Europe/Zurich')->getTimestamp();
        $this->assertSame($limit, DeviceSession::query()->withoutGlobalScopes()->firstOrFail()->expires_at->getTimestamp());
        $this->assertSame($limit, $response->getCookie('eduksx_time_device', false)?->getExpiresTime());
        $this->at('2028-01-12 07:59');
        $this->getJson('/api/v1/me/status')->assertOk();
        $this->at('2028-01-12 08:00');
        $this->getJson('/api/v1/me/status')->assertUnauthorized();
    }

    public function test_verbinden_aus_der_oberflaeche_setzt_die_geraetesitzung(): void
    {
        $this->login($this->person());
        $response = $this->withHeaders(['X-Inertia' => 'true'])
            ->post('/geraete/verbinden', ['installation_id' => (string) Str::uuid7(), 'label' => 'Mein Handy'])
            ->assertStatus(409)->assertHeader('X-Inertia-Location', url('/stempeln'));
        $token = (string) $response->getCookie('eduksx_time_device', false)?->getValue();
        $this->flushHeaders();
        $this->getJson('/api/v1/me/status')->assertJsonPath('is_device_connected', false);
        $this->withUnencryptedCookie('eduksx_time_device', $token)->withCredentials()
            ->getJson('/api/v1/me/status')->assertJsonPath('via_device', false)->assertJsonPath('is_device_connected', true);
    }

    public function test_neues_passwort_beendet_geraete(): void
    {
        $user = $this->person();
        $this->login($user);
        $this->post('/geraete/verbinden', ['installation_id' => (string) Str::uuid7(), 'label' => 'Handy']);
        $new = 'Ein-langes-Muster-Passwort-27';
        $this->put('/konto/passwort', ['current_password' => 'nur-fuer-tests-passwort', 'password' => $new, 'password_confirmation' => $new])->assertSessionHasNoErrors();
        $this->assertSame(0, DeviceSession::query()->whereNull('revoked_at')->count());
    }

    public function test_antwort_verraet_nicht_ob_es_ein_konto_gibt(): void
    {
        $message = ['email' => 'E-Mail oder Passwort stimmt nicht.'];
        $this->login($this->person(), 'falsch-falsch-falsch')->assertSessionHasErrors($message);
        $this->post('/anmelden', ['email' => 'niemand@schule.example', 'password' => 'falsch-falsch-falsch'])->assertSessionHasErrors($message);
    }
}
