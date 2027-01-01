<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Mail\AccountNotice;
use App\Models\AdminRequest;
use App\Models\User;
use EduKSX\Core\Auth\Totp;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;

/** Rolle «Administration» nur mit zweiter Person (Auflage 32, KONZEPT-ROLLEN VM5 und MX22; #30). */
final class AdminRequestTest extends TimeTestCase
{
    private User $first;

    private User $second;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        config(['mail.default' => 'smtp']);
        $this->first = $this->person(Role::Admin);
        $this->second = $this->person(Role::Admin);
        $this->signIn($this->first);
    }

    /** @return array<string, string> */
    private function etag(User $user): array
    {
        return ['If-Match' => sprintf('"%s.%d"', $user->id, $user->fresh()?->lock_version)];
    }

    private function change(User $user, string $role, ?string $email = null): TestResponse
    {
        $user->refresh();

        return $this->putJson("/api/v1/org/users/{$user->id}", ['name' => $user->name, 'email' => $email ?? $user->email, 'role' => $role, 'check' => 'in_person'], $this->etag($user));
    }

    private function confirm(): TestResponse
    {
        return $this->postJson('/api/v1/org/admin-requests/'.AdminRequest::query()->sole()->id.'/confirm');
    }

    public function test_zweite_person_erteilt_die_rolle(): void
    {
        $user = $this->person(Role::Editor);
        $this->change($user, 'admin')->assertOk()->assertJsonPath('role', 'editor');
        $this->change($user, 'admin')->assertStatus(409)->assertJsonPath('code', 'admin_request_refused');
        $this->confirm()->assertStatus(409)->assertJsonPath('code', 'second_person_required');

        DB::table('sessions')->insert(['id' => 'offen', 'user_id' => $user->id, 'payload' => '', 'last_activity' => now()->getTimestamp()]);
        $this->signIn($this->second);
        $props = $this->withHeaders(['Accept' => 'text/html'])->get('/admin/benutzer')->assertOk()->viewData('page')['props'];
        $this->assertSame([$user->name, $user->email, $this->first->name, false], [$props['adminRequests'][0]['name'], $props['adminRequests'][0]['email'], $props['adminRequests'][0]['requested_by'], $props['adminRequests'][0]['is_own']]);
        $this->withHeaders(['Accept' => 'application/json']);
        $this->confirm()->assertOk()->assertJsonPath('role', 'admin');
        $this->assertDatabaseMissing('sessions', ['id' => 'offen']);
        $this->assertSame(0, AdminRequest::query()->count());
        Mail::assertQueued(AccountNotice::class, fn (AccountNotice $mail): bool => $mail->event === 'admin_granted' && $mail->hasTo($user->email));

        // wer die Rolle eben erhalten hat, bestätigt 7 Tage niemanden
        $other = $this->person(Role::Editor);
        $this->change($other, 'admin')->assertOk();
        $this->signIn($user->refresh());
        $this->confirm()->assertStatus(409)->assertJsonPath('code', 'second_person_required');
        $this->travel(7)->days();
        AdminRequest::query()->sole()->update(['expires_at' => now()->addDay()]);
        $this->signIn($user);
        $this->travel(1)->minutes();
        $this->confirm()->assertOk();
    }

    public function test_neues_konto_beginnt_als_mitarbeitende(): void
    {
        $id = $this->postJson('/api/v1/org/users', ['name' => 'Kim Neu', 'email' => 'kim.neu@schule.example', 'role' => 'admin', 'check' => 'in_person'])->assertCreated()->assertJsonPath('role', 'reader')->json('id');
        $user = User::query()->findOrFail($id);
        $this->signIn($this->second);
        $this->confirm()->assertStatus(409)->assertJsonPath('code', 'admin_request_refused');   // noch ohne zweiten Faktor
        $user->forceFill(['two_factor_secret' => Totp::secret(), 'two_factor_confirmed_at' => now()])->save();
        $this->confirm()->assertOk()->assertJsonPath('role', 'admin');
    }

    /** Wer in den Zugang eingreift, bringt das Konto nicht zugleich zur Administration, weder vorher noch nachher. */
    public function test_eingriff_beendet_den_antrag(): void
    {
        $user = $this->person(Role::Editor);
        $this->travel(2)->minutes();
        $this->postJson("/api/v1/org/users/{$user->id}/setup-link", ['check' => 'in_person'], $this->etag($user))->assertOk();
        $this->change($user, 'admin')->assertStatus(409)->assertJsonPath('code', 'admin_request_refused');
        $this->travel(8)->days();
        $this->signIn($this->first);

        $steps = [
            fn () => $this->change($user, 'editor', 'neu@schule.example'),
            fn () => $this->postJson("/api/v1/org/users/{$user->id}/setup-link", ['check' => 'in_person'], $this->etag($user)),
            fn () => $this->change($user, 'reader'),
        ];
        foreach ($steps as $step) {
            $this->change($user, 'admin')->assertOk();
            $step()->assertOk();
            $this->signIn($this->second);
            $this->confirm()->assertStatus(409);
            AdminRequest::query()->sole()->delete();
            $this->travel(8)->days();
            $this->signIn($this->first);
        }
    }

    /** Auflage 49: Auch wer bestätigt, darf den Zugang nicht eben erst übernommen haben. */
    public function test_bestaetigen_nicht_nach_eigenem_eingriff(): void
    {
        $user = $this->person(Role::Editor);
        $this->travel(2)->minutes();
        $this->signIn($this->second);
        $this->postJson("/api/v1/org/users/{$user->id}/setup-link", ['check' => 'in_person'], $this->etag($user))->assertOk();
        $this->signIn($this->first);
        $this->change($user, 'admin')->assertOk();
        $this->signIn($this->second);
        $this->confirm()->assertStatus(409)->assertJsonPath('code', 'second_person_required');
    }

    public function test_ablehnen_sperren_und_ablauf(): void
    {
        $user = $this->person(Role::Editor);
        $this->change($user, 'admin')->assertOk();
        $this->signIn($this->second);
        $this->deleteJson('/api/v1/org/admin-requests/'.AdminRequest::query()->sole()->id)->assertNoContent();
        $this->assertSame(Role::Editor, $user->refresh()->role);

        // wer beantragt hat und gesperrt wird, hinterlässt nichts
        $this->signIn($this->first);
        $this->change($user, 'admin')->assertOk();
        $this->signIn($this->second);
        $this->putJson("/api/v1/org/users/{$this->first->id}/active", ['is_active' => false], $this->etag($this->first))->assertOk();
        $this->assertSame(0, AdminRequest::query()->count());

        $this->change($user, 'admin')->assertOk();
        $this->travel(8)->days();
        $this->signIn($this->person(Role::Admin));
        $this->confirm()->assertStatus(409);
        $this->artisan('time:loeschfristen', ['--ausfuehren' => true])->assertSuccessful();
        $this->assertSame(0, AdminRequest::query()->count());
    }

    public function test_administration_ohne_faktor_nur_auf_dem_server(): void
    {
        $admin = User::factory()->role(Role::Admin)->create();
        $this->postJson("/api/v1/org/users/{$admin->id}/two-factor-link", ['check' => 'in_person'], $this->etag($admin))->assertStatus(409)->assertJsonPath('code', 'server_only');
        // Auflage 50: sonst übernähme jemand ein eben angelegtes Konto vor der ersten Anmeldung
        $this->postJson("/api/v1/org/users/{$admin->id}/setup-link", ['check' => 'in_person'], $this->etag($admin))->assertStatus(409)->assertJsonPath('code', 'server_only');
        $this->change($admin, 'admin', 'fremd@schule.example')->assertStatus(409)->assertJsonPath('code', 'server_only');
    }

    public function test_befehl_erteilt_die_rolle_ohne_zweite_person(): void
    {
        $user = $this->person(Role::Editor);
        $this->change($user, 'admin')->assertOk();
        $question = "Konto «{$user->name}» ({$user->email}, Schulverwaltung) wirklich die Rolle «Administration» geben? Bitte zuerst persönlich prüfen, dass die Person selbst Zugang hat.";
        $this->artisan('time:admin-anlegen', ['email' => $user->email, 'name' => $user->name])->expectsConfirmation($question, 'no')->assertFailed();
        $this->assertSame(Role::Editor, $user->refresh()->role);
        $this->artisan('time:admin-anlegen', ['email' => $user->email, 'name' => $user->name])->expectsConfirmation($question, 'yes')->assertSuccessful();
        $this->assertSame(Role::Admin, $user->refresh()->role);
        $this->assertSame(0, AdminRequest::query()->count());

        $reader = $this->person();
        $this->artisan('time:admin-anlegen', ['email' => $reader->email, 'name' => $reader->name])->assertFailed();
    }
}
