<?php

namespace Tests\Feature;

use App\Auth\SetupLink;
use App\Enums\Role;
use App\Models\AccountRecovery;
use App\Models\AdminRequest;
use App\Models\DeviceSession;
use App\Models\User;
use EduKSX\Core\Auth\Passkeys;
use EduKSX\Core\Auth\Totp;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Support\SoftAuthenticator;

/** Passkeys (KONZEPT-ANMELDUNG §3a, Issue #15) und die Auflagen aus der Datenschutzprüfung des Plans (P3). */
final class PasskeyTest extends TimeTestCase
{
    private const PASSWORD = 'nur-fuer-tests-passwort';

    private function device(): SoftAuthenticator
    {
        return new SoftAuthenticator((string) config('app.url'), (string) parse_url((string) config('app.url'), PHP_URL_HOST), backupEligible: true);
    }

    /** Einrichten in der offenen Sitzung bzw. im ersten Schritt der Anmeldung. */
    private function add(SoftAuthenticator $device, string $label = 'Mein Handy'): TestResponse
    {
        $options = $this->postJson('/anmelden/einrichten/passkey/optionen', ['current_password' => self::PASSWORD])->assertOk()->json();

        return $this->postJson('/anmelden/einrichten/passkey', ['credential' => json_decode($device->register($options), true), 'label' => $label]);
    }

    private function answer(SoftAuthenticator $device, string $path): TestResponse
    {
        $options = $this->postJson($path.'/optionen')->assertOk()->json();

        return $this->postJson($path, ['credential' => json_decode($device->assert($options), true)]);
    }

    private function login(User $user): TestResponse
    {
        return $this->post('/anmelden', ['email' => $user->email, 'password' => self::PASSWORD]);
    }

    private function logout(): void
    {
        $this->post('/abmelden');
        $this->app['auth']->forgetGuards();
    }

    public function test_einrichten_und_ohne_passwort_anmelden(): void
    {
        $user = $this->person();
        $device = $this->device();
        $this->signIn($user);
        $this->postJson('/anmelden/einrichten/passkey/optionen', ['current_password' => 'falsch'])->assertStatus(422);
        $this->add($device)->assertCreated()->assertJsonPath('redirect', url('/anmelden/wiederherstellung'));
        $this->assertCount(8, (array) $user->fresh()?->two_factor_recovery_codes);

        $this->logout();
        $this->answer($device, '/anmelden/passkey')->assertOk();
        $this->assertAuthenticatedAs($user);
        // Anmeldung gilt als beide Faktoren und steht einmal im Protokoll
        $this->assertSame(1, DB::table('security_events')->where('action', 'login.succeeded')->count());
    }

    public function test_an_das_geraet_geht_nur_der_anmeldename(): void
    {
        $user = $this->person();
        $this->signIn($user);
        $options = $this->postJson('/anmelden/einrichten/passkey/optionen', ['current_password' => self::PASSWORD])->assertOk();
        $options->assertDontSee($user->name)->assertDontSee($user->id)->assertJsonPath('user.name', $user->email);
    }

    public function test_unbekannter_passkey_und_gesperrtes_konto_melden_dasselbe(): void
    {
        $user = $this->person();
        $device = $this->device();
        $this->signIn($user);
        $this->add($device);
        $this->logout();
        $user->fresh()?->update(['disabled_at' => now()]);
        $blocked = $this->answer($device, '/anmelden/passkey')->assertStatus(422)->json('detail');
        $unknown = $this->answer($this->device(), '/anmelden/passkey')->assertStatus(422)->json('detail');
        $this->assertSame($blocked, $unknown);
        $this->assertGuest();
    }

    public function test_verwaltung_meldet_sich_mit_passkey_samt_rechten_an(): void
    {
        $user = $this->person(Role::Editor);
        $device = $this->device();
        $this->signIn($user);
        $this->add($device)->assertCreated();
        $this->logout();
        $this->answer($device, '/anmelden/passkey')->assertOk();
        $this->withHeaders(['Accept' => 'text/html'])->get('/verwaltung/personen')->assertOk();
    }

    public function test_zweiter_faktor_nach_dem_passwort(): void
    {
        $user = $this->person();
        $device = $this->device();
        $this->signIn($user);
        $this->add($device);
        $this->logout();
        $this->login($user)->assertRedirect('/anmelden/code');
        $this->assertGuest();
        // das Passwort allein richtet weder Passkey noch Code ein
        $this->postJson('/anmelden/einrichten/passkey/optionen', ['current_password' => self::PASSWORD])->assertForbidden();
        $this->get('/anmelden/einrichten')->assertRedirect('/anmelden');
        $this->answer($device, '/anmelden/code/passkey')->assertOk();
        $this->assertAuthenticatedAs($user);
    }

    /** Auflage 18: Der Code zu einem leeren oder unbestätigten Schlüssel ist kein zweiter Faktor. */
    public function test_leerer_oder_unbestaetigter_schluessel_gilt_nicht(): void
    {
        $user = $this->person();
        $this->signIn($user);
        $this->add($this->device());
        foreach ([null, 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP'] as $secret) {
            User::query()->findOrFail($user->id)->forceFill(['two_factor_secret' => $secret, 'two_factor_confirmed_at' => null, 'two_factor_last_step' => null])->save();
            $code = Totp::code((string) $secret);
            $this->signIn($user);
            $this->postJson('/api/v1/me/step-up', ['code' => $code])->assertStatus(422);
            $this->logout();
            $this->login($user)->assertRedirect('/anmelden/code');
            $this->post('/anmelden/code', ['code' => $code]);
            $this->assertGuest();
        }
    }

    public function test_wiederherstellungscode_mit_passwort(): void
    {
        $user = $this->person();
        $this->signIn($user);
        $this->add($this->device());
        $code = (string) session('recovery_codes')[0];
        $this->logout();
        $this->login($user);
        $this->post('/anmelden/code', ['code' => $code])->assertRedirect('/konto');
        $this->assertCount(7, (array) $user->fresh()?->two_factor_recovery_codes);
    }

    public function test_weiterer_passkey_braucht_eine_frische_bestaetigung(): void
    {
        $user = $this->person();
        $first = $this->device();
        $this->signIn($user);
        $this->add($first);
        $this->travel(11)->minutes();
        $this->postJson('/anmelden/einrichten/passkey/optionen', ['current_password' => self::PASSWORD])->assertStatus(423)->assertJsonPath('code', 'step_up_required');
        $this->answer($first, '/konto/bestaetigung')->assertNoContent();
        $this->add($this->device(), 'Laptop')->assertCreated()->assertJsonPath('redirect', url('/konto'));
        $this->assertSame(2, Passkeys::count($user->id));
        // bei der nächsten Anmeldung zeigt «Konto» die Liste zur Prüfung
        $this->logout();
        $this->answer($first, '/anmelden/passkey')->assertJsonPath('redirect', url('/konto'));
        $this->postJson('/konto/passkeys/geprueft')->assertNoContent();
        $this->logout();
        $this->answer($first, '/anmelden/passkey')->assertJsonPath('redirect', url('/stempeln'));
    }

    public function test_letzter_faktor_mit_pflicht_bleibt(): void
    {
        $user = User::factory()->role(Role::Editor)->create();
        $device = $this->device();
        $this->get(SetupLink::forSecondFactor($user))->assertRedirect('/anmelden');
        $this->login($user)->assertRedirect('/anmelden/einrichten');
        $this->add($device)->assertCreated();
        $this->assertAuthenticatedAs($user);
        $this->deleteJson('/konto/passkeys/'.Passkeys::forOwner($user->id)[0]['id'])->assertStatus(409)->assertJsonPath('code', 'passkey_last_factor');
        $this->assertSame(1, Passkeys::count($user->id));
    }

    public function test_entfernen_beendet_geraete_und_verwirft_die_codes(): void
    {
        $user = $this->person();
        $this->signIn($user);
        $this->add($this->device());
        $this->post('/geraete/verbinden', ['installation_id' => (string) Str::uuid7(), 'label' => 'Handy']);
        $id = Passkeys::forOwner($user->id)[0]['id'];
        $this->putJson("/konto/passkeys/{$id}", ['label' => 'Altes Handy'])->assertNoContent();
        $this->assertSame('Altes Handy', Passkeys::forOwner($user->id)[0]['label']);
        $this->deleteJson("/konto/passkeys/{$id}")->assertNoContent();
        $this->assertSame(0, Passkeys::count($user->id));
        $this->assertNull($user->fresh()?->two_factor_recovery_codes);
        $this->assertSame(0, DeviceSession::query()->whereNull('revoked_at')->count());
    }

    public function test_fremder_passkey_laesst_sich_nicht_aendern(): void
    {
        $owner = $this->person();
        $this->signIn($owner);
        $this->add($this->device());
        $id = Passkeys::forOwner($owner->id)[0]['id'];
        $this->signIn($this->person(Role::Admin));
        $this->putJson("/konto/passkeys/{$id}", ['label' => 'Fremd'])->assertStatus(422);
        $this->deleteJson("/konto/passkeys/{$id}")->assertStatus(422);
        $this->assertSame('Mein Handy', Passkeys::forOwner($owner->id)[0]['label']);
    }

    public function test_verwaltung_sieht_nur_ob_ein_faktor_besteht(): void
    {
        $user = $this->person();
        $this->signIn($user);
        $this->add($this->device());
        $this->getJson('/api/v1/me/export')->assertOk()->assertJsonPath('passkeys.0.label', 'Mein Handy')->assertDontSee('credential_id');
        $this->signIn($this->person(Role::Admin));
        $response = $this->getJson('/api/v1/org/users')->assertOk()->assertDontSee('Mein Handy')->assertDontSee('last_used_on');
        $this->assertTrue(collect($response->json('data'))->firstWhere('id', $user->id)['has_two_factor']);
    }

    /** Auflagen 20 und 22: Zurücksetzen räumt alles weg; dieselbe Person kann danach das Passwort nicht auch noch setzen. */
    public function test_zuruecksetzen_und_vier_augen(): void
    {
        $user = $this->person();
        $this->signIn($user);
        $this->add($this->device());
        $this->post('/geraete/verbinden', ['installation_id' => (string) Str::uuid7(), 'label' => 'Handy']);
        $etag = fn (): array => ['If-Match' => sprintf('"%s.%d"', $user->id, $user->fresh()?->lock_version)];

        $this->travel(2)->minutes();   // das Anlegen des Kontos zählt nicht als Eingriff
        $admin = $this->person(Role::Admin);
        $this->signIn($admin);
        $link = $this->deleteJson("/api/v1/org/users/{$user->id}/two-factor", [], $etag())->assertOk()->assertJsonPath('has_two_factor', false)->json('two_factor_link');
        $this->assertSame(0, Passkeys::count($user->id));
        $this->assertSame(0, DeviceSession::query()->withoutGlobalScopes()->whereNull('revoked_at')->count());
        $this->postJson("/api/v1/org/users/{$user->id}/setup-link", ['check' => 'in_person'], $etag())->assertStatus(409)->assertJsonPath('code', 'second_person_required');
        $this->putJson("/api/v1/org/users/{$user->id}", ['name' => $user->name, 'email' => 'anders@schule.example', 'role' => 'reader', 'check' => 'in_person'], $etag())->assertStatus(409);

        $this->signIn($this->person(Role::Admin));
        $this->postJson("/api/v1/org/users/{$user->id}/setup-link", ['check' => 'in_person'], $etag())->assertOk();
        $this->postJson("/api/v1/org/users/{$user->id}/two-factor-link", ['check' => 'in_person'], $etag())->assertStatus(409);

        // der Link allein öffnet nichts; nach einem weiteren Zurücksetzen gilt er nicht mehr
        $this->logout();
        $this->withHeaders(['Accept' => 'text/html'])->get((string) $link)->assertForbidden();
    }

    public function test_neues_passwort_verlangt_die_pruefung_der_passkeys(): void
    {
        $user = $this->person();
        $device = $this->device();
        $this->signIn($user);
        $this->add($device);
        $this->postJson('/konto/passkeys/geprueft');
        $new = 'Ein-langes-Muster-Passwort-27';
        $this->put('/konto/passwort', ['current_password' => self::PASSWORD, 'password' => $new, 'password_confirmation' => $new])->assertSessionHasNoErrors();
        $this->logout();
        $this->answer($device, '/anmelden/passkey')->assertJsonPath('redirect', url('/konto'));
    }

    public function test_aufgabe_gilt_einmal(): void
    {
        $user = $this->person();
        $device = $this->device();
        $this->signIn($user);
        $this->add($device);
        $this->logout();
        $options = $this->postJson('/anmelden/passkey/optionen')->json();
        $credential = ['credential' => json_decode($device->assert($options), true)];
        $this->postJson('/anmelden/passkey', $credential)->assertOk();
        $this->logout();
        $this->postJson('/anmelden/passkey', $credential)->assertStatus(422);
        $this->assertGuest();
    }

    /** Auflage 26: Der Schlüssel zeigt sich in einer offenen Sitzung erst nach dem Passwort und bleibt nicht liegen. */
    public function test_schluessel_der_app_erst_nach_dem_passwort(): void
    {
        $user = $this->person();
        $this->signIn($user)->withHeaders(['Accept' => 'text/html']);
        $secret = fn (): ?string => $this->get('/anmelden/einrichten')->assertOk()->viewData('page')['props']['secret'];
        $this->assertNull($secret());
        $this->post('/anmelden/einrichten/schluessel', ['current_password' => 'falsch'])->assertSessionHasErrors('current_password');
        $this->assertNull($secret());
        $this->post('/anmelden/einrichten/schluessel', ['current_password' => self::PASSWORD])->assertRedirect('/anmelden/einrichten');
        $first = $secret();
        $this->assertNotNull($first);
        $this->assertNull($user->fresh()?->two_factor_secret);
        $this->signIn($user);
        $this->assertNull($secret());
    }

    /** Auflagen 27 bis 30: alte Links, fremde Zwischenschritte und Herabstufen umgehen die Sperre nicht. */
    public function test_sperre_laesst_sich_nicht_umgehen(): void
    {
        $user = $this->person();   // erhöhte Rechte: ohne Mailserver nur auf dem Server
        $etag = fn (User $of): array => ['If-Match' => sprintf('"%s.%d"', $of->id, $of->fresh()?->lock_version)];
        [$first, $second] = [$this->person(Role::Admin), $this->person(Role::Admin)];

        // 27: Link von gestern gilt nach dem Zurücksetzen nicht mehr
        $this->signIn($first);
        $link = $this->postJson("/api/v1/org/users/{$user->id}/setup-link", ['check' => 'in_person'], $etag($user))->assertOk()->json('setup_link');
        $this->travel(8)->days();
        $this->signIn($first);
        $this->deleteJson("/api/v1/org/users/{$user->id}/two-factor", [], $etag($user))->assertOk();
        $this->withHeaders(['Accept' => 'text/html'])->get((string) $link)->assertForbidden();
        $this->withHeaders(['Accept' => 'application/json']);

        // 28: der Link einer zweiten Person hebt die Sperre der ersten nicht auf
        $this->signIn($second);
        $this->postJson("/api/v1/org/users/{$user->id}/two-factor-link", ['check' => 'in_person'], $etag($user))->assertOk();
        $this->signIn($first);
        $this->postJson("/api/v1/org/users/{$user->id}/setup-link", ['check' => 'in_person'], $etag($user))->assertStatus(409);

        // 28: eine geänderte E-Mail zählt wie ein neues Passwort
        $other = $this->person(Role::Editor);
        $this->travel(2)->minutes();   // das Anlegen des Kontos zählt nicht als Eingriff
        $this->putJson("/api/v1/org/users/{$other->id}", ['name' => $other->name, 'email' => 'neu@schule.example', 'role' => 'editor', 'check' => 'in_person'], $etag($other))->assertOk();
        $this->deleteJson("/api/v1/org/users/{$other->id}/two-factor", [], $etag($other))->assertStatus(409);

        // 29: herabstufen und dann zurücksetzen
        $this->putJson("/api/v1/org/users/{$second->id}", ['name' => $second->name, 'email' => $second->email, 'role' => 'reader'], $etag($second))->assertOk();
        $this->deleteJson("/api/v1/org/users/{$second->id}/two-factor", [], $etag($second))->assertStatus(409);
        $this->postJson("/api/v1/org/users/{$second->id}/setup-link", ['check' => 'in_person'], $etag($second))->assertStatus(409);

        // 30: nach Ablauf der Links gelöscht
        $this->assertGreaterThan(0, AccountRecovery::query()->count());
        $this->travel(8)->days();
        $this->artisan('time:loeschfristen', ['--ausfuehren' => true])->assertSuccessful();
        $this->assertSame(0, AccountRecovery::query()->withoutGlobalScopes()->count());
    }

    /** Auflage 32: Ein eben angelegtes Konto der Administration ersetzt die zweite Person nicht. */
    public function test_neue_administration_wartet_mit_dem_zuruecksetzen(): void
    {
        $user = $this->person(Role::Editor);
        $etag = fn (User $of): array => ['If-Match' => sprintf('"%s.%d"', $of->id, $of->fresh()?->lock_version)];
        [$first, $second] = [$this->person(Role::Admin), $this->person(Role::Admin)];
        $promoted = $this->person(Role::Editor);
        $this->signIn($first);
        $this->putJson("/api/v1/org/users/{$promoted->id}", ['name' => $promoted->name, 'email' => $promoted->email, 'role' => 'admin'], $etag($promoted))->assertOk();
        $this->signIn($second);
        $this->postJson('/api/v1/org/admin-requests/'.AdminRequest::query()->sole()->id.'/confirm')->assertOk();
        $this->signIn($promoted->refresh());
        $this->postJson("/api/v1/org/users/{$user->id}/setup-link", ['check' => 'in_person'], $etag($user))->assertStatus(409)->assertJsonPath('code', 'second_person_required');
        $this->travel(25)->hours();
        $this->signIn($promoted->fresh());
        $this->postJson("/api/v1/org/users/{$user->id}/setup-link", ['check' => 'in_person'], $etag($user))->assertOk();
    }

    /** Auflagen 20 und 33: Ein kurzer Wechsel der Rolle macht aus dem Passwort-Link keinen Passkey. */
    public function test_rollenwechsel_umgeht_die_sperre_nicht(): void
    {
        $etag = fn (User $of): array => ['If-Match' => sprintf('"%s.%d"', $of->id, $of->fresh()?->lock_version)];
        $admin = $this->person(Role::Admin);
        $user = $this->person(Role::Editor);
        $user->update(['two_factor_secret' => null, 'two_factor_confirmed_at' => null, 'two_factor_recovery_codes' => null]);
        $this->travel(2)->days();
        $this->signIn($admin);
        $role = fn (string $role): TestResponse => $this->putJson("/api/v1/org/users/{$user->id}", ['name' => $user->name, 'email' => $user->email, 'role' => $role], $etag($user));
        foreach ([true, false] as $isLinkFirst) {
            $this->signIn($admin);
            $steps = [fn () => $this->postJson("/api/v1/org/users/{$user->id}/setup-link", ['check' => 'in_person'], $etag($user))->assertOk(), fn () => $role('reader')->assertOk()];
            foreach ($isLinkFirst ? $steps : array_reverse($steps) as $step) {
                $step();
            }
            $this->signIn($user->fresh(), false);
            $this->postJson('/anmelden/einrichten/passkey/optionen', ['current_password' => self::PASSWORD])->assertForbidden();
            $this->withHeaders(['Accept' => 'text/html'])->get('/anmelden/einrichten')->assertRedirect('/konto');
            $this->withHeaders(['Accept' => 'application/json'])->travel(6)->days();
            $this->signIn($user->fresh(), false);
            $this->postJson('/anmelden/einrichten/passkey/optionen', ['current_password' => self::PASSWORD])->assertForbidden();
            $this->travel(25)->hours();
            $this->signIn($user->fresh(), false);
            $this->postJson('/anmelden/einrichten/passkey/optionen', ['current_password' => self::PASSWORD])->assertOk();
            $this->signIn($admin);
            $role('editor')->assertOk();
        }
    }

    /** Auflage 36: Auch der Link für den zweiten Faktor hilft derselben Person 7 Tage nicht, gezählt ab dem gesetzten Passwort. */
    public function test_frist_zaehlt_ab_dem_gesetzten_passwort(): void
    {
        $etag = fn (User $of): array => ['If-Match' => sprintf('"%s.%d"', $of->id, $of->fresh()?->lock_version)];
        $user = User::factory()->create(['last_login_on' => '2026-12-01']);
        [$first, $second] = [$this->person(Role::Admin), $this->person(Role::Admin)];
        $this->travel(2)->days();
        $this->signIn($first);
        $link = (string) $this->postJson("/api/v1/org/users/{$user->id}/setup-link", ['check' => 'in_person'], $etag($user))->assertOk()->json('setup_link');
        $this->travel(71)->hours();
        $this->logout();
        $this->withHeaders(['Accept' => 'text/html'])->post($link, ['password' => 'Neues-Muster-Passwort-2027', 'password_confirmation' => 'Neues-Muster-Passwort-2027'])->assertRedirect('/anmelden');
        $this->withHeaders(['Accept' => 'application/json'])->travel(6)->days();
        $this->signIn($first);
        $this->postJson("/api/v1/org/users/{$user->id}/two-factor-link", ['check' => 'in_person'], $etag($user))->assertStatus(409)->assertJsonPath('code', 'second_person_required');
        $this->signIn($second);
        $this->postJson("/api/v1/org/users/{$user->id}/two-factor-link", ['check' => 'in_person'], $etag($user))->assertOk();
    }

    /** Sperren entwertet offene Links endgültig, auch wenn das Konto danach wieder offen ist. */
    public function test_link_gilt_nach_dem_entsperren_nicht_mehr(): void
    {
        $etag = fn (User $of): array => ['If-Match' => sprintf('"%s.%d"', $of->id, $of->fresh()?->lock_version)];
        $user = $this->person();
        $this->signIn($this->person(Role::Admin));
        $link = (string) $this->postJson("/api/v1/org/users/{$user->id}/setup-link", ['check' => 'in_person'], $etag($user))->assertOk()->json('setup_link');
        $this->travel(1)->minutes();
        foreach ([false, true] as $isActive) {
            $this->putJson("/api/v1/org/users/{$user->id}/active", ['is_active' => $isActive, 'check' => 'in_person'], $etag($user))->assertOk();
        }
        $this->withHeaders(['Accept' => 'text/html'])->get($link)->assertForbidden();
    }

    /** Auflagen 33 und 35: Der Passwort-Link öffnet bei einem benutzten Konto keinen Passkey; der Server sperrt für alle. */
    public function test_link_allein_genuegt_nicht_fuer_ein_bestehendes_konto(): void
    {
        $this->withHeaders(['Accept' => 'text/html']);
        $user = User::factory()->create(['last_login_on' => '2026-12-01']);
        $data = ['password' => 'Neues-Muster-Passwort-2027', 'password_confirmation' => 'Neues-Muster-Passwort-2027'];
        $this->post(SetupLink::for($user), $data)->assertRedirect('/anmelden');
        $this->get('/anmelden/einrichten')->assertRedirect('/anmelden');
        $new = User::factory()->create(['last_login_on' => null]);
        $this->post(SetupLink::for($new), $data)->assertRedirect('/anmelden/einrichten');

        $editor = $this->person(Role::Editor);
        $this->travel(2)->minutes();   // das Anlegen des Kontos zählt nicht als Eingriff
        $this->artisan('time:zweiten-faktor-zuruecksetzen', ['email' => $editor->email, '--force' => true])->assertSuccessful();
        $this->withHeaders(['Accept' => 'application/json'])->signIn($this->person(Role::Admin));
        $this->postJson("/api/v1/org/users/{$editor->id}/setup-link", ['check' => 'in_person'], ['If-Match' => sprintf('"%s.%d"', $editor->id, $editor->fresh()?->lock_version)])->assertStatus(409);
    }
}
