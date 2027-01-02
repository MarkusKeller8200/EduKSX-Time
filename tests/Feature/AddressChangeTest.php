<?php

namespace Tests\Feature;

use App\Auth\AddressChange;
use App\Auth\Recovery;
use App\Enums\RecoveryKind;
use App\Enums\Role;
use App\Mail\AccountNotice;
use App\Models\User;
use EduKSX\Core\Accounts\AccountManagementMail;
use EduKSX\Core\Auth\Passkeys;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/** Geänderte E-Mail: Links gehen an die bisherige, bis die neue bestätigt ist (ZF5, Auflage 55; #38), und Prüfweg der Anfrage (ZF11; #46). */
final class AddressChangeTest extends TimeTestCase
{
    private const NEW = 'neu@schule.example';

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        config(['mail.default' => 'smtp', 'eduksx.account_management.contact' => 'kontrolle@schule.example']);
        $this->admin = $this->person(Role::Admin);
    }

    private function member(bool $withFactor = true): User
    {
        $factory = $withFactor ? User::factory()->withTwoFactor() : User::factory();
        $user = $factory->create(['last_login_on' => '2027-01-11']);
        $this->travel(2)->minutes();

        return $user;
    }

    /** @return array<string, string> */
    private function etag(User $user): array
    {
        return ['If-Match' => sprintf('"%s.%d"', $user->id, $user->fresh()?->lock_version)];
    }

    private function change(User $user, string $email = self::NEW, ?string $check = null): TestResponse
    {
        return $this->putJson("/api/v1/org/users/{$user->id}", ['name' => $user->name, 'email' => $email, 'role' => $user->role->value, 'check' => $check], $this->etag($user));
    }

    private function confirm(User $user): TestResponse
    {
        return $this->postJson("/api/v1/org/users/{$user->id}/email-confirmation", ['check' => 'in_person'], $this->etag($user));
    }

    /** Auflage 55: Dieselbe Person ändert die E-Mail, wartet und setzt zurück. Der Link geht trotzdem nicht an ihre Adresse. */
    public function test_eine_person_allein_uebernimmt_kein_konto(): void
    {
        $user = $this->member();
        $previous = $user->email;
        $this->signIn($this->admin);
        $this->change($user)->assertOk()->assertJsonPath('previous_email', $previous);
        Mail::assertQueued(AccountNotice::class, fn (AccountNotice $mail): bool => $mail->event === 'email_changed' && $mail->hasTo($previous));
        $this->travel(8)->days();
        $this->signIn($this->admin);
        $this->change($user, 'nochmals@schule.example')->assertOk()->assertJsonPath('previous_email', $previous);
        $this->confirm($user)->assertStatus(409)->assertJsonPath('code', 'second_person_required');
        $this->travel(8)->days();
        $this->signIn($this->admin);
        $this->confirm($user)->assertStatus(409)->assertJsonPath('code', 'second_person_required');
        $this->deleteJson("/api/v1/org/users/{$user->id}/two-factor", [], $this->etag($user))->assertOk()->assertJsonPath('reset_status', 'issued');
        $links = Mail::queued(AccountManagementMail::class, fn (AccountManagementMail $mail): bool => $mail->url !== null);
        $this->assertCount(1, $links);
        $this->assertTrue($links->first()?->hasTo($previous));
        $this->assertFalse($links->first()->hasTo('nochmals@schule.example'));
    }

    public function test_person_bestaetigt_mit_faktor_von_vorher(): void
    {
        $user = $this->member();
        $previous = $user->email;
        $this->signIn($this->admin);
        $this->change($user)->assertOk();
        $this->signIn($user)->withSession(['eduksx.step_up_at' => 0])->postJson('/api/v1/me/email-confirmation', ['email' => self::NEW])->assertStatus(423);
        $this->signIn($user)->postJson('/api/v1/me/email-confirmation', ['email' => 'andere@schule.example'])->assertStatus(409)->assertJsonPath('code', 'changed_meanwhile');
        $this->assertNotNull($this->getJson('/api/v1/me/export')->assertOk()->json('email_unconfirmed_since'));
        $this->postJson('/api/v1/me/email-confirmation', ['email' => self::NEW])->assertNoContent();
        $this->assertSame(self::NEW, $user->fresh()?->trustedEmail());
        $this->assertNull($user->fresh()->email_changed_by_id);
        Mail::assertQueued(AccountNotice::class, fn (AccountNotice $mail): bool => $mail->event === 'email_confirmed' && $mail->hasTo($previous));
        $this->assertDatabaseHas('security_events', ['action' => 'account.email_confirmed']);
        $this->postJson('/api/v1/me/email-confirmation', ['email' => self::NEW])->assertStatus(409)->assertJsonPath('code', 'already_confirmed');
    }

    /** Einen Faktor von nachher könnte sich eingerichtet haben, wer die E-Mail geändert hat, auch nach einer weiteren Änderung. */
    public function test_neuer_faktor_bestaetigt_nicht(): void
    {
        $user = $this->member(withFactor: false);
        $this->signIn($this->admin);
        $this->change($user)->assertOk();
        $this->travel(8)->days();
        $user->refresh()->update(['two_factor_secret' => 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP', 'two_factor_confirmed_at' => now()]);
        $this->travel(1)->days();
        $this->signIn($this->admin);
        $this->change($user, 'nochmals@schule.example')->assertOk();
        $this->signIn($user)->postJson('/api/v1/me/email-confirmation', ['email' => 'nochmals@schule.example'])->assertStatus(409)->assertJsonPath('code', 'second_person_required');
        $this->withHeaders(['Accept' => 'text/html'])->get('/konto')->assertInertia(fn ($page) => $page->where('mayConfirmEmail', false));
    }

    /** Ein Passkey trägt nur den Tag: Am Tag der Änderung ist nicht zu erkennen, ob er älter ist. */
    public function test_passkey_bestaetigt_nur_von_einem_frueheren_tag(): void
    {
        $user = $this->member(withFactor: false);
        $this->signIn($this->admin);
        $this->change($user)->assertOk();
        $row = ['id' => (string) Str::uuid7(), 'account_id' => $user->id, 'user_handle' => str_repeat('x', 32), 'credential_id' => str_repeat('x', 32), 'public_key' => 'x', 'sign_count' => 0, 'label' => 'Laptop', 'backup_eligible' => false, 'created_on' => now()->toDateString()];
        DB::table(Passkeys::TABLE)->insert($row);
        $this->assertFalse(AddressChange::mayConfirm($user->refresh()));
        DB::table(Passkeys::TABLE)->update(['created_on' => now()->subDay()->toDateString()]);
        $this->assertTrue(AddressChange::mayConfirm($user));
    }

    public function test_andere_person_der_administration_bestaetigt(): void
    {
        $user = $this->member();
        $second = $this->person(Role::Admin);
        $this->signIn($this->admin);
        $this->change($user)->assertOk();
        $this->withHeaders(['Accept' => 'text/html'])->get('/admin/benutzer')->assertInertia(fn ($page) => $page->where('ownEmailChanges', [$user->id]));
        $this->withHeaders(['Accept' => 'application/json'])->signIn($second);
        $this->confirm($user)->assertOk()->assertJsonPath('previous_email', null)->assertJsonPath('email', self::NEW);
    }

    public function test_bisherige_adresse_bleibt_fuer_anmeldung_und_meldungen(): void
    {
        $user = $this->member(withFactor: false);
        $previous = $user->email;
        $this->signIn($this->admin);
        $this->change($user)->assertOk();
        // niemand sonst erhält sie, solange Links dorthin gehen
        $this->postJson('/api/v1/org/users', ['name' => 'Kim Neu', 'email' => $previous, 'role' => 'reader'])->assertUnprocessable();
        $this->artisan('time:admin-anlegen', ['email' => $previous, 'name' => 'Kim Neu'])->assertFailed();
        $this->postJson("/api/v1/org/users/{$user->id}/setup-link", [], $this->etag($user))->assertOk();
        foreach ([$previous, self::NEW] as $address) {
            Mail::assertQueued(AccountNotice::class, fn (AccountNotice $mail): bool => $mail->event === 'password_link' && $mail->hasTo($address));
            $this->post('/abmelden');
            $this->app['auth']->forgetGuards();
            $this->withHeaders(['Accept' => 'text/html'])->post('/anmelden', ['email' => $address, 'password' => 'nur-fuer-tests-passwort'])->assertSessionHasNoErrors();
            $this->assertAuthenticatedAs($user);
        }
        // zurück auf die bisherige Adresse: nichts mehr zu bestätigen
        $this->withHeaders(['Accept' => 'application/json'])->signIn($this->admin);
        $this->change($user, $previous)->assertOk()->assertJsonPath('previous_email', null);
        Mail::assertQueued(AccountNotice::class, fn (AccountNotice $mail): bool => $mail->event === 'email_restored' && $mail->hasTo($previous));
        Mail::assertNotQueued(AccountNotice::class, fn (AccountNotice $mail): bool => $mail->event === 'email_replaced');
    }

    /** Für die Adressen der Notfallkonten gilt die Kontosperre nicht; ein gewöhnliches Konto darf keine haben. */
    public function test_adresse_der_notfallkonten_ist_gesperrt(): void
    {
        $user = $this->member();
        $this->signIn($this->admin);
        $this->change($user, 'Toni@Notfall.invalid')->assertUnprocessable()->assertJsonStructure(['errors' => ['email']]);
    }

    public function test_wer_bestaetigt_hat_den_zugang_nicht_selbst_beruehrt(): void
    {
        $user = $this->member();
        $this->signIn($this->admin);
        $this->change($user)->assertOk();
        // wer die Rolle noch keine 7 Tage hat
        $new = $this->person(Role::Admin);
        Recovery::record($new, RecoveryKind::AdminGranted, $this->admin);
        $this->signIn($new);
        $this->confirm($user)->assertStatus(409)->assertJsonPath('code', 'second_person_required');
        // wer das Passwort gerade zurückgesetzt hat
        $second = $this->person(Role::Admin);
        Recovery::record($user, RecoveryKind::Password, $second);
        $this->signIn($second);
        $this->confirm($user)->assertStatus(409)->assertJsonPath('code', 'second_person_required');
        // das eigene Konto nie auf diesem Weg
        $own = $this->person(Role::Admin);
        $own->update(['previous_email' => 'frueher@schule.example', 'email_unconfirmed_since' => now(), 'email_changed_by_id' => $this->admin->id]);
        $this->signIn($own);
        $this->confirm($own)->assertStatus(409)->assertJsonPath('code', 'second_person_required');
        $this->assertNotNull($user->fresh()?->previous_email);
    }

    public function test_nie_benutztes_konto_ist_eine_korrektur(): void
    {
        $user = User::factory()->create(['last_login_on' => null]);
        $this->signIn($this->admin);
        $this->change($user)->assertOk()->assertJsonPath('previous_email', null);
        Mail::assertQueued(AccountNotice::class, fn (AccountNotice $mail): bool => $mail->event === 'email_replaced');
    }

    public function test_bestaetigung_auf_dem_server(): void
    {
        $user = $this->member();
        $this->artisan('time:email-bestaetigen', ['email' => $user->email])->assertFailed();
        $this->signIn($this->admin);
        $this->change($user)->assertOk();
        $question = 'Gehört '.self::NEW." wirklich «{$user->name}»? Bitte zuerst persönlich oder mit einem Rückruf auf eine schon bekannte Nummer prüfen, nicht bei der Person, die die E-Mail geändert hat.";
        $this->artisan('time:email-bestaetigen', ['email' => self::NEW])->expectsConfirmation($question, 'no')->assertFailed();
        $this->assertNotNull($user->fresh()?->previous_email);
        $this->artisan('time:email-bestaetigen', ['email' => self::NEW])->expectsConfirmation($question, 'yes')->assertSuccessful();
        $this->assertNull($user->fresh()->previous_email);
    }

    /** ZF11: ab erhöhten Rechten nie ohne Prüfweg; die Abweisung steht im Protokoll. */
    public function test_erhoehte_rechte_verlangen_den_pruefweg(): void
    {
        $editor = $this->person(Role::Editor);
        $editor->update(['last_login_on' => '2027-01-11']);
        $this->travel(2)->minutes();
        $this->signIn($this->admin);
        $this->change($editor)->assertUnprocessable()->assertJsonStructure(['errors' => ['check']]);
        $this->assertDatabaseHas('security_events', ['action' => 'accounts.check_missing']);
        $this->assertNotSame(self::NEW, $editor->fresh()?->email);
        $this->postJson("/api/v1/org/users/{$editor->id}/setup-link", [], $this->etag($editor))->assertUnprocessable();
        $this->postJson("/api/v1/org/users/{$editor->id}/setup-link", ['check' => 'telefon'], $this->etag($editor))->assertUnprocessable();
        $this->putJson("/api/v1/org/users/{$editor->id}/active", ['is_active' => false], $this->etag($editor))->assertOk();
        $this->putJson("/api/v1/org/users/{$editor->id}/active", ['is_active' => true], $this->etag($editor))->assertUnprocessable();
        $this->putJson("/api/v1/org/users/{$editor->id}/active", ['is_active' => true, 'check' => 'call_back'], $this->etag($editor))->assertOk();
        $this->change($editor, check: 'in_person')->assertOk();
        $this->assertDatabaseHas('security_events', ['action' => 'accounts.request_checked']);
        // ohne neue E-Mail und beim eigenen Konto braucht es keine Angabe
        $this->change($editor, self::NEW)->assertOk();
        $this->change($this->admin, 'selbst@schule.example')->assertOk()->assertJsonPath('previous_email', null);
    }

    public function test_kontosperre_nennt_minuten(): void
    {
        $this->withHeaders(['Accept' => 'text/html']);
        $user = $this->member();
        foreach (range(1, 10) as $attempt) {
            $this->travel(61)->seconds();
            $this->post('/anmelden', ['email' => $user->email, 'password' => 'falsch']);
        }
        $this->travel(61)->seconds();
        $this->post('/anmelden', ['email' => $user->email, 'password' => 'nur-fuer-tests-passwort'])->assertSessionHasErrors('email');
        $this->assertMatchesRegularExpression('/in \d+ Minuten nochmals/', (string) session('errors')->first('email'));
    }
}
