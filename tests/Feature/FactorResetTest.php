<?php

namespace Tests\Feature;

use App\Auth\SetupLink;
use App\Enums\Role;
use App\Mail\AccountNotice;
use App\Models\AccountRecovery;
use App\Models\SupervisorAssignment;
use App\Models\User;
use App\Time\LocalTime;
use EduKSX\Core\Accounts\AccountManagementMail;
use EduKSX\Core\Accounts\FactorReset;
use EduKSX\Core\Auth\Totp;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;

/** Zweiten Faktor zurücksetzen mit Mail, persönlichem Code und zweiter Person (KONZEPT-ANMELDUNG §3c, PP6; #30). */
final class FactorResetTest extends TimeTestCase
{
    private const PASSWORD = 'nur-fuer-tests-passwort';

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        config(['mail.default' => 'smtp', 'eduksx.account_management.contact' => 'kontrolle@schule.example']);
    }

    private function reset(User $user, ?string $check = 'in_person'): TestResponse
    {
        return $this->deleteJson("/api/v1/org/users/{$user->id}/two-factor", array_filter(['check' => $check]), $this->etag($user));
    }

    /** @return array<string, string> */
    private function etag(User $user): array
    {
        return ['If-Match' => sprintf('"%s.%d"', $user->id, $user->fresh()?->lock_version)];
    }

    private function link(User $user): string
    {
        $mail = Mail::queued(AccountManagementMail::class, fn (AccountManagementMail $mail): bool => $mail->hasTo($user->email))->last();
        self::assertInstanceOf(AccountManagementMail::class, $mail);

        return (string) $mail->url;
    }

    private function login(User $user): TestResponse
    {
        $this->post('/abmelden');
        $this->app['auth']->forgetGuards();

        return $this->password($user);
    }

    /** In derselben Sitzung, z. B. nach dem Öffnen eines Links. */
    private function password(User $user): TestResponse
    {
        return $this->post('/anmelden', ['email' => $user->email, 'password' => self::PASSWORD]);
    }

    private function enroll(): void
    {
        $page = $this->withHeaders(['Accept' => 'text/html'])->get('/anmelden/einrichten')->assertOk();
        $secret = str_replace(' ', '', (string) $page->viewData('page')['props']['secret']);
        $this->post('/anmelden/einrichten', ['code' => Totp::code($secret)])->assertRedirect('/anmelden/wiederherstellung');
    }

    /** Auflage 39: Nach dem Zurücksetzen öffnet das Passwort allein nichts, der Link aus der Mail nur mit dem Code. */
    public function test_link_per_mail_und_code_persoenlich(): void
    {
        $user = User::factory()->withTwoFactor()->create();
        $this->travel(2)->minutes();
        $admin = $this->person(Role::Admin);
        $this->signIn($admin);
        $code = $this->reset($user)->assertOk()->assertJsonPath('reset_status', 'issued')->assertJsonPath('two_factor_link', null)
            ->assertJsonPath('needs_factor_link', true)->assertJsonPath('has_two_factor', false)->json('reset_code');
        $this->assertNotEmpty($code);
        Mail::assertQueued(AccountManagementMail::class, fn (AccountManagementMail $mail): bool => $mail->hasTo('kontrolle@schule.example'));
        Mail::assertQueued(AccountManagementMail::class, fn (AccountManagementMail $mail): bool => $mail->hasTo($user->email) && ! str_contains($mail->render(), (string) $code));

        // weder das Passwort noch ein neuer Link daneben
        $this->postJson("/api/v1/org/users/{$user->id}/two-factor-link", ['check' => 'in_person'], $this->etag($user))->assertStatus(409)->assertJsonPath('code', 'reset_again');
        $this->postJson("/api/v1/org/users/{$user->id}/setup-link", ['check' => 'in_person'], $this->etag($user))->assertStatus(409);
        $this->withHeaders(['Accept' => 'text/html']);
        $this->login($user)->assertSessionHasErrors('email');
        $this->assertGuest();

        $url = (string) parse_url($this->link($user), PHP_URL_PATH);
        $this->withHeaders(['Accept' => 'text/html'])->get($url)->assertOk()->assertHeader('Referrer-Policy', 'no-referrer')->assertSee('content="no-referrer"', false);
        $this->post($url, ['code' => 'falsch-falsch'])->assertSessionHasErrors('code');
        $this->post($url, ['code' => self::PASSWORD])->assertSessionHasErrors('code');
        $this->post($url, ['code' => $code])->assertRedirect('/anmelden/einrichten');
        // bis zum neuen Faktor bleibt das Konto zu
        $this->assertNotNull($user->fresh()?->factor_link_required_at);
        $this->enroll();
        $this->assertNull($user->fresh()?->factor_link_required_at);
        $this->assertAuthenticatedAs($user);
        Mail::assertQueued(AccountNotice::class, fn (AccountNotice $mail): bool => $mail->event === 'factor_added' && $mail->hasTo($user->email));
        $this->get($url)->assertForbidden();
        $this->login($user)->assertRedirect('/anmelden/code');
    }

    public function test_erhoehte_rechte_brauchen_eine_zweite_person(): void
    {
        $user = $this->person(Role::Editor);
        $this->travel(2)->minutes();
        [$first, $second] = [$this->person(Role::Admin), $this->person(Role::Admin)];
        $this->signIn($first);
        // ohne Prüfweg geht es nicht, und es bleibt nichts zurück (ZF11)
        $this->reset($user, null)->assertStatus(409)->assertJsonPath('code', 'reset_refused');
        $this->reset($user, 'mail')->assertUnprocessable()->assertJsonValidationErrors('check');
        $this->assertSame([0, 0], [FactorReset::query()->count(), AccountRecovery::query()->where('user_id', $user->id)->where('created_by_id', $first->id)->count()]);
        $this->reset($user, 'call_back')->assertOk()->assertJsonPath('reset_status', 'pending')->assertJsonPath('reset_code', null)->assertJsonPath('has_two_factor', true);
        Mail::assertNothingQueued();
        $id = FactorReset::query()->sole()->id;
        $this->postJson("/api/v1/org/factor-resets/{$id}/confirm")->assertStatus(409);

        $this->signIn($second);
        $props = $this->withHeaders(['Accept' => 'text/html'])->get('/admin/benutzer')->assertOk()->viewData('page')['props'];
        $this->assertSame($user->name, $props['pendingResets'][0]['name']);
        $this->assertFalse($props['pendingResets'][0]['is_own']);
        $this->withHeaders(['Accept' => 'application/json']);
        $this->assertNotEmpty($this->postJson("/api/v1/org/factor-resets/{$id}/confirm")->assertOk()->json('reset_code'));
        $this->assertFalse((bool) $user->fresh()?->hasTwoFactor());
        // beide haben gehandelt: keine der zwei setzt auch das Passwort zurück
        foreach ([$first, $second] as $admin) {
            $this->signIn($admin);
            $this->postJson("/api/v1/org/users/{$user->id}/setup-link", ['check' => 'in_person'], $this->etag($user))->assertStatus(409);
        }
        $this->signIn($this->person(Role::Admin));
        $this->postJson("/api/v1/org/users/{$user->id}/setup-link", ['check' => 'in_person'], $this->etag($user))->assertOk();
    }

    public function test_ablehnen_und_herabstufen(): void
    {
        $user = $this->person(Role::Editor);
        $this->travel(2)->minutes();
        [$first, $second] = [$this->person(Role::Admin), $this->person(Role::Admin)];
        $this->signIn($first);
        $this->reset($user)->assertOk();
        $this->signIn($second);
        $this->deleteJson('/api/v1/org/factor-resets/'.FactorReset::query()->sole()->id)->assertNoContent();
        $this->assertTrue((bool) $user->fresh()?->hasTwoFactor());

        // kurz herabgestuft bleibt geschützt: Mitarbeitende brauchen weiter die zweite Person, frühere Administration den Server
        $third = $this->person(Role::Admin);
        $this->signIn($third);
        $this->putJson("/api/v1/org/users/{$user->id}", ['name' => $user->name, 'email' => $user->email, 'role' => 'reader'], $this->etag($user))->assertOk();
        $this->reset($user)->assertOk()->assertJsonPath('reset_status', 'pending');
        $this->putJson("/api/v1/org/users/{$first->id}", ['name' => $first->name, 'email' => $first->email, 'role' => 'reader'], $this->etag($first))->assertOk();
        $this->signIn($second);
        $this->reset($first)->assertStatus(409)->assertJsonPath('code', 'server_only');

        // wer gesperrt wird, hat nichts mehr in Gang
        $this->putJson("/api/v1/org/users/{$third->id}/active", ['is_active' => false], $this->etag($third))->assertOk();
        $this->assertSame(0, FactorReset::query()->whereIn('status', FactorReset::OPEN)->count());
    }

    public function test_geaenderte_adresse_sperrt_sieben_tage(): void
    {
        $user = User::factory()->withTwoFactor()->create(['last_login_on' => now()->format('Y-m-d')]);
        $old = $user->email;
        $this->travel(2)->minutes();
        $this->signIn($this->person(Role::Admin));
        $this->putJson("/api/v1/org/users/{$user->id}", ['name' => $user->name, 'email' => 'neu@schule.example', 'role' => 'reader', 'check' => 'in_person'], $this->etag($user))->assertOk();
        Mail::assertQueued(AccountNotice::class, fn (AccountNotice $mail): bool => $mail->event === 'email_changed' && $mail->hasTo($old));
        $other = $this->person(Role::Admin);
        $this->signIn($other);
        $this->reset($user)->assertStatus(409)->assertJsonPath('code', 'address_changed');
        $this->travel(8)->days();
        $this->signIn($other);
        $this->reset($user)->assertOk()->assertJsonPath('reset_status', 'issued');
    }

    /** Ohne Mailserver oder Funktionsadresse: persönlicher Link mit Passwort, erhöhte Rechte nur auf dem Server. */
    public function test_ohne_mailserver(): void
    {
        config(['mail.default' => 'log']);
        $user = User::factory()->withTwoFactor()->create();
        $editor = $this->person(Role::Editor);
        $this->travel(2)->minutes();
        $this->signIn($this->person(Role::Admin));
        $this->reset($editor)->assertStatus(409)->assertJsonPath('code', 'server_only');
        $link = (string) $this->reset($user)->assertOk()->assertJsonPath('reset_code', null)->json('two_factor_link');
        $this->withHeaders(['Accept' => 'text/html']);
        $this->login($user)->assertSessionHasErrors('email');
        $this->get($link)->assertRedirect('/anmelden');
        $this->password($user)->assertRedirect('/anmelden/einrichten');
        $this->enroll();
        $this->assertNull($user->fresh()?->factor_link_required_at);
        Mail::assertNothingQueued();
    }

    public function test_erster_faktor_mit_link_per_mail(): void
    {
        $user = User::factory()->role(Role::Editor)->create();
        $this->travel(2)->minutes();
        $this->signIn($this->person(Role::Admin));
        $this->postJson("http://boese.example/api/v1/org/users/{$user->id}/two-factor-link", ['check' => 'in_person'], $this->etag($user) + ['X-Forwarded-Host' => 'boese.example'])->assertOk()->assertJsonPath('two_factor_link', null);
        $mail = Mail::queued(AccountNotice::class, fn (AccountNotice $mail): bool => $mail->event === 'factor_link' && $mail->hasTo($user->email))->sole();
        $this->assertStringContainsString('Zweiten Faktor einrichten', (string) $mail->envelope()->subject);
        $this->assertStringNotContainsString('&amp;', $mail->render());
        $this->assertStringStartsWith(config('app.url').'/anmelden/', (string) $mail->url);
        $this->withHeaders(['Accept' => 'text/html'])->get((string) $mail->url)->assertRedirect('/anmelden');
        $this->password($user)->assertRedirect('/anmelden/einrichten');
    }

    /** Auflage 41: Sperren und Entsperren beendet geöffnete Links und begonnene Anmeldungen, auch ohne früheren Eingriff. */
    public function test_sperren_beendet_begonnenes(): void
    {
        $user = User::factory()->withTwoFactor()->create();
        $fresh = User::factory()->role(Role::Editor)->create();
        $setup = SetupLink::for($fresh);
        $admin = $this->person(Role::Admin);
        $this->withHeaders(['Accept' => 'text/html']);
        $this->login($user)->assertRedirect('/anmelden/code');
        $pending = session()->all();
        $this->get(SetupLink::forSecondFactor($fresh))->assertRedirect('/anmelden');
        $opened = session()->all();
        $this->signIn($admin);
        foreach ([$user, $fresh] as $account) {
            foreach ([false, true] as $isActive) {
                $this->putJson("/api/v1/org/users/{$account->id}/active", ['is_active' => $isActive, 'check' => 'in_person'], $this->etag($account))->assertOk();
            }
        }
        $this->app['auth']->forgetGuards();
        $this->flushSession();
        $this->withSession($pending)->get('/anmelden/code')->assertRedirect('/anmelden');
        $this->flushSession();
        $this->withSession($opened);
        $this->password($fresh)->assertRedirect('/konto');
        $this->get($setup)->assertForbidden();
    }

    /** Vergessenes Passwort nach dem Zurücksetzen: Der Passwort-Link ersetzt den Link für den Faktor nicht. */
    public function test_passwort_link_oeffnet_kein_zurueckgesetztes_konto(): void
    {
        $user = User::factory()->withTwoFactor()->create();
        $this->artisan('time:zweiten-faktor-zuruecksetzen', ['email' => $user->email, '--force' => true])->assertFailed();   // nicht neben dem Weg mit Mail
        config(['eduksx.account_management.contact' => null]);
        $this->artisan('time:zweiten-faktor-zuruecksetzen', ['email' => $user->email, '--force' => true])->assertSuccessful();
        Mail::assertQueued(AccountNotice::class, fn (AccountNotice $mail): bool => $mail->event === 'factor_reset');
        $data = ['password' => 'Ein-langes-Muster-Passwort-27', 'password_confirmation' => 'Ein-langes-Muster-Passwort-27'];
        $this->withHeaders(['Accept' => 'text/html'])->post(SetupLink::for($user->refresh()), $data)->assertRedirect('/anmelden');
        Mail::assertQueued(AccountNotice::class, fn (AccountNotice $mail): bool => $mail->event === 'password_changed');
        $this->post('/anmelden', ['email' => $user->email, 'password' => $data['password']])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    /** Befehl des Core auf dem Server, auch für die Administration; sperrt danach für alle. */
    public function test_befehl_auf_dem_server(): void
    {
        $user = $this->person(Role::Admin);
        $this->travel(2)->minutes();
        $command = ['konto' => $user->id, '--organisation' => $user->organization_id, '--auftrag' => 'T-1'];
        $this->artisan('eduksx:zweiter-faktor', $command + ['--kuerzel' => 'ab'])->assertSuccessful();
        $this->assertNull($user->fresh()?->factor_link_required_at);   // erst die zweite Person führt aus
        $this->artisan('eduksx:zweiter-faktor', $command + ['--kuerzel' => 'cd', '--bestaetigen' => true])->expectsConfirmation('Alle Faktoren dieses Kontos löschen und seine Sitzungen beenden?', 'yes')->assertSuccessful();
        $this->assertNotNull($user->fresh()?->factor_link_required_at);
        $this->signIn($this->person(Role::Admin));
        $this->postJson("/api/v1/org/users/{$user->id}/setup-link", ['check' => 'in_person'], $this->etag($user))->assertStatus(409);
    }

    /** Eine heute begonnene Zuteilung hinterlässt beim Beenden keine Zeile; das Konto bleibt trotzdem 7 Tage geschützt. */
    public function test_eben_beendete_zuteilung_bleibt_geschuetzt(): void
    {
        $supervisor = User::factory()->withTwoFactor()->create();
        $this->travel(2)->minutes();
        $this->person(Role::Admin);   // zweite Person
        $this->signIn($this->person(Role::Admin));
        $assignment = SupervisorAssignment::query()->create(['user_id' => $this->person()->id, 'supervisor_id' => $supervisor->id, 'valid_from' => LocalTime::today()]);
        $this->deleteJson("/api/v1/org/supervisor-assignments/{$assignment->id}", [], ['If-Match' => sprintf('"%s.%d"', $assignment->id, $assignment->lock_version)])->assertSuccessful();
        $this->assertDatabaseMissing('supervisor_assignments', ['id' => $assignment->id]);
        $this->reset($supervisor)->assertOk()->assertJsonPath('reset_status', 'pending');
    }

    /** Scheitert der Vorgang im Core, bleibt auch keine Sperre zurück. */
    public function test_abgewiesener_vorgang_hinterlaesst_nichts(): void
    {
        $user = $this->person(Role::Editor);
        $this->travel(2)->minutes();
        $this->person(Role::Admin);   // zweite Person
        $this->signIn($this->person(Role::Admin));
        $this->reset($user)->assertOk();
        $count = AccountRecovery::query()->count();
        $this->reset($user)->assertStatus(409)->assertJsonPath('code', 'reset_refused');
        $this->assertSame($count, AccountRecovery::query()->count());
    }
}
