<?php

namespace Tests\Feature;

use App\Auth\DeviceSessions;
use App\Auth\PasskeyDuty;
use App\Auth\SetupLink;
use App\Enums\Role;
use App\Mail\AccountNotice;
use App\Models\User;
use EduKSX\Core\Access\EmergencyAccountSetup;
use EduKSX\Core\Accounts\AccountManagementMail;
use EduKSX\Core\Accounts\PasskeyMail;
use EduKSX\Core\Auth\Passkeys;
use EduKSX\Core\Auth\Totp;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\SoftAuthenticator;

/** Passkey-Pflicht für alle Konten (KONZEPT-ANMELDUNG §3d PP1 bis PP10; #30). */
final class PasskeyDutyTest extends TimeTestCase
{
    private const PASSWORD = 'nur-fuer-tests-passwort';

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        config(['mail.default' => 'smtp', 'eduksx.account_management.contact' => 'kontrolle@schule.example', 'eduksx.federation.emergency_contacts' => 'leitung@schule.example, betrieb@schule.example']);
        $this->withHeaders(['Accept' => 'text/html']);
    }

    /** Pflicht direkt einschalten; über die Oberfläche in {@see test_einschalten_prueft_die_voraussetzungen()}. */
    private function enable(): void
    {
        DB::table('auth_passkey_requirement_changes')->insert(['id' => (string) Str::uuid7(), 'stage' => 'on', 'reason' => 'admin', 'changed_at' => now()]);
        $this->travel(1)->minutes();
    }

    private function device(): SoftAuthenticator
    {
        return new SoftAuthenticator((string) config('app.url'), (string) parse_url((string) config('app.url'), PHP_URL_HOST), backupEligible: true);
    }

    /** @return TestResponse<Response> */
    private function login(User $user, string $password = self::PASSWORD): TestResponse
    {
        $this->flushSession();
        $this->app['auth']->forgetGuards();

        return $this->post('/anmelden', ['email' => $user->email, 'password' => $password]);
    }

    private function link(User $user, string $kind = 'setup'): string
    {
        $mail = Mail::queued(PasskeyMail::class, fn (PasskeyMail $mail): bool => $mail->kind === $kind && $mail->hasTo($user->email))->last();
        self::assertInstanceOf(PasskeyMail::class, $mail);

        return (string) $mail->url;
    }

    /** @return list<string> Wiederherstellungscodes */
    private function create(SoftAuthenticator $device, ?string $password = null): array
    {
        $options = $this->postJson('/anmelden/passkey-neu/optionen')->assertOk()->json();
        $this->postJson('/anmelden/passkey-neu', ['credential' => json_decode($device->register($options), true), 'label' => 'Laptop', ...($password !== null ? ['password' => $password] : [])])
            ->assertCreated()->assertJsonPath('redirect', url('/anmelden/passkey-codes'));
        $this->assertGuest();
        $codes = $this->withHeaders(['Accept' => 'text/html'])->get('/anmelden/passkey-codes')->assertOk()->viewData('page')['props']['codes'];
        $this->assertCount(8, $codes);

        return $codes;
    }

    private function signInWithPasskey(SoftAuthenticator $device, User $user): void
    {
        $options = $this->postJson('/anmelden/passkey/optionen')->assertOk()->json();
        $this->postJson('/anmelden/passkey', ['credential' => json_decode($device->assert($options), true)])->assertOk();
        $this->withHeaders(['Accept' => 'text/html']);
        $this->assertAuthenticatedAs($user);
    }

    /** Konto mit Passkey, eingerichtet unter der Pflicht. @return array{User, SoftAuthenticator, list<string>} */
    private function equipped(Role $role = Role::Reader): array
    {
        $user = User::factory()->role($role)->create(['last_login_on' => '2026-12-01']);
        $device = $this->device();
        $this->travel(31)->days();
        $this->login($user);
        $this->post($this->link($user), ['secret' => self::PASSWORD])->assertRedirect('/anmelden/passkey-neu');
        $codes = $this->create($device);

        return [$user->refresh(), $device, $codes];
    }

    public function test_waehrend_der_frist_geht_das_passwort_mit_hinweis(): void
    {
        $user = $this->person();
        $this->enable();
        $this->login($user)->assertRedirect('/konto');
        $this->assertAuthenticatedAs($user);
        $this->get('/konto')->assertOk()->assertInertia(fn ($page) => $page->where('passkeyDueOn', '2027-02-11'));
        // aus der offenen Sitzung entsteht kein erster Passkey und kein Code
        $this->postJson('/anmelden/einrichten/passkey/optionen', ['current_password' => self::PASSWORD])->assertForbidden();
        $this->withHeaders(['Accept' => 'text/html'])->get('/anmelden/einrichten')->assertRedirect('/konto');

        $this->get('/anmelden/passkey-einrichten')->assertOk()->assertInertia(fn ($page) => $page->component('auth/passkey-start')->where('needsCode', false));
        $this->post('/anmelden/passkey-einrichten', ['password' => 'falsch'])->assertSessionHasErrors();
        Mail::assertNothingQueued();
        $this->post('/anmelden/passkey-einrichten', ['password' => self::PASSWORD])->assertRedirect('/konto');
        $link = $this->link($user);
        $this->get($link)->assertOk()->assertHeader('Referrer-Policy', 'no-referrer')->assertDontSee($user->email)->assertInertia(fn ($page) => $page->where('needs', 'password'));
        $this->post($link, ['secret' => 'falsch'])->assertSessionHasErrors('secret');
        $this->post($link, ['secret' => self::PASSWORD])->assertRedirect('/anmelden/passkey-neu');
        $this->assertGuest();
        $device = $this->device();
        $this->create($device);
        $this->get($link)->assertForbidden();
        $this->signInWithPasskey($device, $user);
        $this->get('/konto')->assertInertia(fn ($page) => $page->where('passkeyDueOn', null));
    }

    public function test_nach_der_frist_fuehrt_das_passwort_nur_zum_einrichten(): void
    {
        $user = $this->person();
        $this->enable();
        $this->travel(31)->days();
        $this->login($user)->assertRedirect('/anmelden');
        $this->assertGuest();
        $this->link($user);
        // auch der Link der Administration öffnet nichts
        $this->withHeaders(['Accept' => 'application/json'])->signIn($this->adminWithPasskey());
        $this->postJson("/api/v1/org/users/{$user->id}/two-factor-link", [], $this->etag($user))->assertStatus(409)->assertJsonPath('code', 'sign_in_first');
        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $this->withHeaders(['Accept' => 'text/html'])->get(SetupLink::forSecondFactor($user));
        $this->post('/anmelden', ['email' => $user->email, 'password' => self::PASSWORD])->assertRedirect('/anmelden');
        $this->assertGuest();
        $this->get('/anmelden/einrichten')->assertRedirect('/anmelden');
    }

    public function test_code_von_vor_der_pflicht_belegt_die_einrichtung(): void
    {
        $user = $this->person(Role::Editor);
        $this->enable();
        $this->travel(8)->days();   // erhöhte Rechte: 7 Tage
        $this->login($user)->assertRedirect('/anmelden/passkey-einrichten');
        $this->assertGuest();
        $this->post('/anmelden/code', ['code' => $this->code($user)])->assertSessionHasErrors('code');
        $this->assertGuest();
        $this->post('/anmelden/passkey-einrichten', ['password' => self::PASSWORD, 'code' => '000000'])->assertSessionHasErrors();
        $this->travel(1)->minutes();
        $this->post('/anmelden/passkey-einrichten', ['password' => self::PASSWORD, 'code' => $this->code($user)])->assertRedirect('/anmelden/passkey-neu');
        $device = $this->device();
        $this->create($device);
        $this->signInWithPasskey($device, $user);
    }

    public function test_mit_passkey_genuegen_passwort_und_codes_nicht_mehr(): void
    {
        $this->enable();
        [$user, $device, $codes] = $this->equipped();
        $this->login($user)->assertRedirect('/anmelden/code');
        $this->get('/anmelden/code')->assertInertia(fn ($page) => $page->where('hasTotp', false)->where('mayRecover', false));
        $this->post('/anmelden/code', ['code' => $codes[0]])->assertSessionHasErrors('code');
        $this->assertGuest();
        $this->assertCount(8, (array) $user->fresh()?->two_factor_recovery_codes);

        // letzter Passkey bleibt
        $this->signInWithPasskey($device, $user);
        $id = Passkeys::forOwner($user->id)[0]['id'];
        $this->deleteJson("/konto/passkeys/{$id}")->assertStatus(409);
        // ein Wiederherstellungscode bestätigt auch keine heikle Aktion
        $this->postJson('/api/v1/me/step-up', ['code' => $codes[0]])->assertStatus(422);
        $this->postJson('/konto/wiederherstellungscodes')->assertCreated();
        $this->withSession(['eduksx.step_up_passkey_at' => null, 'eduksx.step_up_at' => null, 'auth.second_factor_at' => null])->postJson('/konto/wiederherstellungscodes')->assertStatus(423);
    }

    public function test_verlorenes_geraet_mit_wiederherstellungscode(): void
    {
        $this->enable();
        [$user, , $codes] = $this->equipped();
        $answer = $this->post('/anmelden/passkey-verloren', ['email' => 'unbekannt@schule.example'])->assertRedirect('/anmelden')->getSession()?->get('status');
        $this->assertSame($answer, $this->post('/anmelden/passkey-verloren', ['email' => $user->email])->assertRedirect('/anmelden')->getSession()?->get('status'));
        $link = $this->link($user, 'recovery');
        $this->get($link)->assertInertia(fn ($page) => $page->where('needs', 'recovery_code'));
        $this->post($link, ['secret' => self::PASSWORD])->assertSessionHasErrors('secret');
        $this->post($link, ['secret' => $codes[0]])->assertRedirect('/anmelden/passkey-neu');
        $new = $this->device();
        $needs = $this->get('/anmelden/passkey-neu')->assertOk()->viewData('page')['props']['needsNewPassword'];
        $this->create($new, $needs ? 'Neues-Muster-Passwort-2027' : null);
        $this->signInWithPasskey($new, $user);
        $this->assertNotNull($user->fresh()?->passkey_notice_at);   // den alten prüfen und entfernen
    }

    public function test_zuruecksetzen_fuehrt_zum_passkey_mit_neuem_passwort(): void
    {
        $this->enable();
        [$user] = $this->equipped();
        $this->travel(2)->minutes();
        $this->withHeaders(['Accept' => 'application/json'])->signIn($this->adminWithPasskey());
        $code = $this->deleteJson("/api/v1/org/users/{$user->id}/two-factor", [], $this->etag($user))->assertOk()->json('reset_code');
        $mail = Mail::queued(AccountManagementMail::class, fn (AccountManagementMail $mail): bool => $mail->hasTo($user->email))->last();
        $this->assertInstanceOf(AccountManagementMail::class, $mail);
        $this->withHeaders(['Accept' => 'text/html'])->login($user)->assertSessionHasErrors('email');
        $this->post((string) $mail->url, ['code' => 'falsch'])->assertSessionHasErrors('code');
        $this->post((string) $mail->url, ['code' => $code])->assertRedirect('/anmelden/passkey-neu');
        $this->get('/anmelden/passkey-neu')->assertInertia(fn ($page) => $page->where('needsNewPassword', true)->where('minimum', 15));
        $device = $this->device();
        $options = $this->postJson('/anmelden/passkey-neu/optionen')->assertOk()->json();
        $this->postJson('/anmelden/passkey-neu', ['credential' => json_decode($device->register($options), true), 'label' => 'Laptop', 'password' => 'zu-kurz'])->assertStatus(422);
        $this->create($device, 'Neues-Muster-Passwort-2027');
        $this->signInWithPasskey($device, $user);
        $this->assertNull($user->fresh()?->factor_link_required_at);
    }

    /** Auflage 40: Wer den Link zum Passwort kennt, kommt ohne das Postfach der Person nicht zum Passkey. */
    public function test_neues_konto_braucht_den_link_an_die_eigene_adresse(): void
    {
        $this->enable();
        $user = User::factory()->create(['last_login_on' => null]);
        $link = SetupLink::for($user);
        $this->post($link, ['password' => 'Muster-2027-x', 'password_confirmation' => 'Muster-2027-x'])->assertSessionHasErrors('password');
        $password = 'Neues-Muster-Passwort-2027';
        $this->post($link, ['password' => $password, 'password_confirmation' => $password])->assertRedirect('/anmelden');
        $this->assertGuest();
        $this->get('/anmelden/einrichten')->assertRedirect('/anmelden');
        $this->post($this->link($user), ['secret' => $password])->assertRedirect('/anmelden/passkey-neu');
        $device = $this->device();
        $this->create($device);
        $this->signInWithPasskey($device, $user);
    }

    public function test_befristete_ausnahme(): void
    {
        $user = $this->person();
        $editor = $this->person(Role::Editor);
        $this->enable();
        $this->travel(31)->days();
        $admin = $this->adminWithPasskey();
        $this->withHeaders(['Accept' => 'application/json'])->signIn($admin);
        $path = "/api/v1/org/users/{$user->id}/passkey-exception";
        $this->putJson($path, ['days' => 91])->assertStatus(422);
        $this->putJson("/api/v1/org/users/{$editor->id}/passkey-exception", ['days' => 5])->assertStatus(409);
        $this->putJson("/api/v1/org/users/{$admin->id}/passkey-exception", ['days' => 5])->assertStatus(409);
        $this->putJson($path, ['days' => 5])->assertOk()->assertJsonPath('exception_until', '2027-02-17');
        $this->withHeaders(['Accept' => 'text/html'])->get('/admin/benutzer')->assertInertia(fn ($page) => $page->where('passkeyExceptions', [['user_id' => $user->id, 'until' => '2027-02-17']]));

        $this->signIn($user);
        $export = $this->withHeaders(['Accept' => 'application/json'])->getJson('/api/v1/me/export')->assertOk();
        $this->assertStringStartsWith('2027-02-17', (string) $export->json('passkey_exception.until'));
        $export->assertDontSee($admin->id);
        $this->signIn($admin);

        // während der Ausnahme: Passwort und Code, den der Link der Administration einrichtet
        $this->withHeaders(['Accept' => 'application/json']);
        $this->postJson("/api/v1/org/users/{$user->id}/two-factor-link", [], $this->etag($user))->assertOk()->assertJsonPath('two_factor_link', null);
        $link = (string) Mail::queued(AccountNotice::class, fn (AccountNotice $mail): bool => $mail->event === 'factor_link' && $mail->hasTo($user->email))->last()?->url;
        $this->withHeaders(['Accept' => 'text/html'])->login($user)->assertSessionHasErrors('email');
        $this->get($link)->assertRedirect('/anmelden');
        $this->post('/anmelden', ['email' => $user->email, 'password' => self::PASSWORD])->assertRedirect('/anmelden/einrichten');
        $secret = str_replace(' ', '', (string) $this->get('/anmelden/einrichten')->assertOk()->viewData('page')['props']['secret']);
        $this->post('/anmelden/einrichten', ['code' => Totp::code($secret)])->assertRedirect('/anmelden/wiederherstellung');
        $user->refresh()->forceFill(['two_factor_last_step' => null])->save();   // die Uhr der Codes läuft im Test nicht mit
        $this->login($user)->assertRedirect('/anmelden/code');
        $this->post('/anmelden/code', ['code' => $this->code($user)])->assertRedirect();
        $this->assertAuthenticatedAs($user);

        $this->withHeaders(['Accept' => 'application/json'])->signIn($admin);
        $this->deleteJson($path)->assertNoContent();
        $this->withHeaders(['Accept' => 'text/html'])->login($user)->assertRedirect('/anmelden');
        $this->assertGuest();
        $this->link($user);   // der Code entstand erst nach dem Einschalten und belegt darum nichts
    }

    public function test_neue_erhoehte_rechte_geben_sieben_tage(): void
    {
        $user = $this->person();
        $this->enable();
        $this->travel(15)->days();
        $user->update(['role' => Role::Editor, 'role_changed_at' => now()]);
        $this->assertFalse(PasskeyDuty::isOverdue($user));
        $this->travel(8)->days();
        $this->assertTrue(PasskeyDuty::isOverdue($user));
    }

    public function test_datenauskunft_nennt_offenen_link_und_aufgehobene_sperre(): void
    {
        $user = $this->person();
        $this->enable();
        $at = now()->toDateTimeString();
        DB::table('account_passkey_states')->insert(['id' => (string) Str::uuid7(), 'organization_id' => $user->organization_id, 'account_id' => $user->id, 'restored_at' => $at, 'created_at' => $at, 'updated_at' => $at]);
        DB::table('account_passkey_links')->insert(['id' => (string) Str::uuid7(), 'organization_id' => $user->organization_id, 'account_id' => $user->id, 'purpose' => 'setup', 'token_hash' => str_repeat('a', 64), 'expires_at' => $at, 'created_at' => $at]);
        $this->signIn($user);
        $export = $this->withHeaders(['Accept' => 'application/json'])->getJson('/api/v1/me/export')->assertOk()->assertJsonPath('passkey_lock.deactivated_at', null);
        $this->assertNotNull($export->json('passkey_lock.restored_at'));
        $this->assertNotNull($export->json('passkey_link.expires_at'));
        $export->assertDontSee(str_repeat('a', 64));
    }

    public function test_einschalten_prueft_die_voraussetzungen(): void
    {
        $admin = $this->adminWithPasskey();
        $user = $this->person();
        $this->withHeaders(['Accept' => 'application/json'])->signIn($admin);
        $path = '/api/v1/org/passkey-requirement';
        $this->putJson($path, ['is_on' => true])->assertStatus(409)->assertJsonPath('code', 'requirement_refused');
        foreach ([1, 2] as $number) {
            $credentials = EmergencyAccountSetup::credentials($number);
            EmergencyAccountSetup::store($number, $credentials, (int) Totp::verify($credentials['secret'], Totp::code($credentials['secret'], time() - 30), null), 'T-1');
        }
        config(['mail.default' => 'log']);
        $this->putJson($path, ['is_on' => true])->assertStatus(409)->assertJsonPath('code', 'mail_missing');
        config(['mail.default' => 'smtp']);
        $this->signIn($this->person(Role::Editor));
        $this->putJson($path, ['is_on' => true])->assertForbidden();
        $this->signIn($admin);
        $this->putJson($path, ['is_on' => true])->assertOk()->assertJsonPath('is_on', true);
        $this->assertTrue(PasskeyDuty::isOn());
        Mail::assertQueued(AccountNotice::class, fn (AccountNotice $mail): bool => $mail->event === 'passkey_required' && $mail->hasTo($user->email));
        $this->withHeaders(['Accept' => 'text/html'])->get('/admin/system')->assertInertia(fn ($page) => $page->where('passkeyDuty.on_since', '2027-01-12')->where('passkeyDuty.problems', []));
        $this->withHeaders(['Accept' => 'application/json']);
        $this->putJson($path, ['is_on' => false])->assertStatus(423);   // nur mit dem Passkey bestätigt
        $this->withSession(['eduksx.step_up_passkey_at' => now()->getTimestamp()])->putJson($path, ['is_on' => false])->assertOk()->assertJsonPath('is_on', false);
    }

    public function test_taeglicher_lauf_sperrt_und_entsperren_macht_nicht_privilegiert(): void
    {
        $user = $this->person();
        $this->enable();
        $this->travel(121)->days();
        $this->artisan('eduksx:passkey-pflicht', ['--nachfuehren' => true])->assertSuccessful();
        $this->assertSame('no_passkey', $user->refresh()->lock_reason);
        $this->assertFalse($user->isActive());
        $this->withHeaders(['Accept' => 'application/json'])->signIn($this->adminWithPasskey());
        $this->putJson("/api/v1/org/users/{$user->id}/active", ['is_active' => true], $this->etag($user))->assertOk()->assertJsonPath('lock_reason', null);
        // Entsperren öffnet nichts: Es braucht das Zurücksetzen, und dafür keine zweite Person
        $this->withHeaders(['Accept' => 'text/html'])->login($user)->assertSessionHasErrors('email');
        $this->travel(2)->minutes();
        $this->withHeaders(['Accept' => 'application/json'])->signIn($this->adminWithPasskey());
        $response = $this->deleteJson("/api/v1/org/users/{$user->id}/two-factor", [], $this->etag($user))->assertOk()->assertJsonPath('reset_status', 'issued');
        $this->finishReset($user, (string) $response->json('reset_code'));
    }

    /** Pflicht wieder aus und kein Mailserver mehr: Der Weg der Administration hebt die Sperre des Core auf. */
    public function test_gesperrtes_konto_nach_ausgeschalteter_pflicht(): void
    {
        $user = $this->person();
        $this->enable();
        $this->travel(121)->days();
        $this->artisan('eduksx:passkey-pflicht', ['--nachfuehren' => true])->assertSuccessful();
        $this->artisan('eduksx:passkey-pflicht', ['stand' => 'off', '--auftrag' => 'T-1', '--kuerzel' => 'ab'])->assertSuccessful();
        $this->assertTrue(PasskeyDuty::isOn());   // erst die zweite Person schaltet aus
        $this->artisan('eduksx:passkey-pflicht', ['stand' => 'off', '--auftrag' => 'T-1', '--kuerzel' => 'cd', '--bestaetigen' => true])->assertSuccessful();
        config(['mail.default' => 'log']);
        $user->refresh()->update(['disabled_at' => null, 'lock_reason' => null]);
        $this->login($user)->assertSessionHasErrors('email');
        $this->get(SetupLink::forSecondFactor($user->refresh()))->assertRedirect('/anmelden');
        $this->post('/anmelden', ['email' => $user->email, 'password' => self::PASSWORD])->assertRedirect('/anmelden/einrichten');
        $secret = str_replace(' ', '', (string) $this->get('/anmelden/einrichten')->viewData('page')['props']['secret']);
        $this->post('/anmelden/einrichten', ['code' => Totp::code($secret)])->assertRedirect('/anmelden/wiederherstellung');
        $this->login($user)->assertRedirect('/anmelden/code');
    }

    public function test_erhoehte_rechte_setzt_erst_die_zweite_person_zurueck(): void
    {
        $this->enable();
        [$user] = $this->equipped(Role::Editor);
        $this->travel(2)->minutes();
        [$first, $second] = [$this->adminWithPasskey(), $this->adminWithPasskey()];
        $this->withHeaders(['Accept' => 'application/json'])->signIn($first);
        $this->deleteJson("/api/v1/org/users/{$user->id}/two-factor", ['check' => 'in_person'], $this->etag($user))->assertOk()->assertJsonPath('reset_status', 'pending');
        $id = DB::table('account_factor_resets')->value('id');
        $this->postJson("/api/v1/org/factor-resets/{$id}/confirm")->assertStatus(409);
        $this->signIn($second);
        $this->finishReset($user, (string) $this->postJson("/api/v1/org/factor-resets/{$id}/confirm")->assertOk()->json('reset_code'));
    }

    /** Wer Adresse und Passwort eines Kontos kennt, weil es sie geändert hat, erhält 7 Tage lang keinen Link. */
    public function test_eingriff_der_administration_sperrt_den_link(): void
    {
        $user = User::factory()->create(['last_login_on' => '2026-12-01']);
        $this->enable();
        $this->travel(31)->days();
        $admin = $this->adminWithPasskey();
        $this->withHeaders(['Accept' => 'application/json'])->signIn($admin);
        $link = (string) $this->postJson("/api/v1/org/users/{$user->id}/setup-link", [], $this->etag($user))->assertOk()->json('setup_link');
        $password = 'Neues-Muster-Passwort-2027';
        $this->withHeaders(['Accept' => 'text/html'])->flushSession();
        $this->app['auth']->forgetGuards();
        $this->post($link, ['password' => $password, 'password_confirmation' => $password])->assertRedirect('/anmelden');
        $this->login($user, $password)->assertSessionHasErrors('email');
        Mail::assertNotQueued(PasskeyMail::class);
        $this->travel(8)->days();
        $this->login($user, $password)->assertSessionHasNoErrors()->assertRedirect('/anmelden');
        $this->link($user);

        $other = User::factory()->create(['last_login_on' => '2026-12-01', 'email_changed_at' => now()]);
        $this->login($other)->assertSessionHasErrors('email');
        Mail::assertNotQueued(PasskeyMail::class, fn (PasskeyMail $mail): bool => $mail->hasTo($other->email));
    }

    public function test_unbenutzter_alter_passkey_ist_keine_sackgasse(): void
    {
        $user = $this->person();
        $this->register($user, $this->device());
        $this->travel(2)->days();
        $this->enable();
        $this->login($user)->assertRedirect('/anmelden/code');
        $this->get('/anmelden/code')->assertInertia(fn ($page) => $page->where('maySetUp', true));
        $this->get('/anmelden/passkey-einrichten')->assertOk();
        $this->travel(31)->days();
        $this->login($user)->assertRedirect('/anmelden');
        $this->link($user);
    }

    public function test_ohne_mailserver_setzt_unter_der_pflicht_niemand_zurueck(): void
    {
        $user = $this->person();
        $this->enable();
        config(['mail.default' => 'log']);
        $this->artisan('time:zweiten-faktor-zuruecksetzen', ['email' => $user->email, '--force' => true])->assertFailed();
        $this->withHeaders(['Accept' => 'application/json'])->signIn($this->adminWithPasskey());
        $this->deleteJson("/api/v1/org/users/{$user->id}/two-factor", [], $this->etag($user))->assertStatus(409)->assertJsonPath('code', 'mail_missing');
    }

    public function test_notfallkonto_bleibt_ausgenommen(): void
    {
        $credentials = EmergencyAccountSetup::credentials(1);
        EmergencyAccountSetup::store(1, $credentials, (int) Totp::verify($credentials['secret'], Totp::code($credentials['secret'], time() - 30), null), 'T-1');
        $this->enable();
        $this->travel(200)->days();
        $this->artisan('eduksx:passkey-pflicht', ['--nachfuehren' => true])->assertSuccessful();
        $this->post('/anmelden', ['email' => $credentials['login'], 'password' => $credentials['password']])->assertRedirect('/anmelden/code');
        $this->post('/anmelden/code', ['code' => Totp::code($credentials['secret'])])->assertRedirect('/admin/system');
    }

    /** PP10: Nach der Frist stempelt auch ein verbundenes Gerät nicht mehr. */
    public function test_verbundenes_geraet_nach_der_frist(): void
    {
        $user = $this->person();
        $this->enable();
        $cookie = DeviceSessions::connect($user, (string) Str::uuid(), 'Handy');
        $request = fn (): Request => Request::create('/', cookies: [$cookie->getName() => $cookie->getValue()]);
        $this->travel(20)->days();
        $this->assertNotNull(DeviceSessions::resolve($request()));
        $this->travel(11)->days();
        $this->assertNull(DeviceSessions::resolve($request()));
    }

    public function test_ohne_pflicht_bleibt_alles_wie_bisher(): void
    {
        $user = $this->person();
        $this->login($user)->assertRedirect('/stempeln');
        $this->get('/anmelden/passkey-einrichten')->assertRedirect('/konto');
        $this->get('/anmelden/passkey-neu')->assertRedirect('/anmelden');
        $this->get('/konto')->assertInertia(fn ($page) => $page->where('passkeyDueOn', null));
    }

    /** Link und Code nach dem Zurücksetzen bis zur Anmeldung mit dem neuen Passkey. */
    private function finishReset(User $user, string $code): void
    {
        $mail = Mail::queued(AccountManagementMail::class, fn (AccountManagementMail $mail): bool => $mail->hasTo($user->email))->last();
        $this->assertInstanceOf(AccountManagementMail::class, $mail);
        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $this->withHeaders(['Accept' => 'text/html'])->post((string) $mail->url, ['code' => $code])->assertRedirect('/anmelden/passkey-neu');
        $device = $this->device();
        $this->create($device, 'Neues-Muster-Passwort-2027');
        $this->signInWithPasskey($device, $user);
    }

    private function adminWithPasskey(): User
    {
        $admin = $this->person(Role::Admin);
        $this->register($admin, $this->device());
        DB::table(Passkeys::TABLE)->where('account_id', $admin->id)->update(['last_used_on' => now()->toDateString()]);

        return $admin->refresh();
    }

    /** Ohne Umweg über die Seiten, z. B. für einen Passkey von vor der Pflicht. */
    private function register(User $user, SoftAuthenticator $device): void
    {
        $this->app['auth']->forgetGuards();
        $request = Request::create('/');
        $request->setLaravelSession($this->app['session.store']);
        $options = Passkeys::registrationOptions($request, $user->id, $user->email, $user->email);
        Passkeys::register($request, $user->id, $device->register(json_decode(json_encode($options, JSON_THROW_ON_ERROR), true)), 'Test');
    }

    private function code(User $user): string
    {
        return Totp::code((string) $user->fresh()?->two_factor_secret);
    }

    /** @return array<string, string> */
    private function etag(User $user): array
    {
        return ['If-Match' => sprintf('"%s.%d"', $user->id, $user->fresh()?->lock_version)];
    }
}
