<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Absence;
use App\Models\AbsenceType;
use App\Models\Organization;
use App\Models\TimeModel;
use App\Models\User;
use EduKSX\Core\OrganizationContext;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route as RouteFacade;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;

/** Rechte je Rolle und Trennung der Schulen, erlaubt und verboten. */
final class AccessTest extends TimeTestCase
{
    private const PAGES = [
        '/verlauf' => ['reader', 'editor', 'admin', 'supervisor'],
        '/abwesenheiten' => ['reader', 'editor', 'admin', 'supervisor'],
        '/korrekturen' => ['reader', 'editor', 'admin', 'supervisor'],
        '/monat' => ['reader', 'editor', 'admin', 'supervisor'],
        '/jahr' => ['reader', 'editor', 'admin', 'supervisor'],
        '/konto' => ['reader', 'editor', 'admin', 'supervisor'],
        '/geraete/verbinden' => ['reader', 'editor', 'admin', 'supervisor'],
        '/team' => ['supervisor'],
        '/verwaltung/personen' => ['editor', 'admin'],
        '/verwaltung/regeln' => ['editor', 'admin'],
        '/verwaltung/arten' => ['editor', 'admin'],
        '/verwaltung/arbeitsorte' => ['editor', 'admin'],
        '/verwaltung/kalender' => ['editor', 'admin'],
        '/verwaltung/monate' => ['editor', 'admin'],
        '/verwaltung/monate/2026-12/export' => ['editor', 'admin'],
        '/admin/benutzer' => ['admin'],
        '/admin/system' => ['admin'],
    ];

    /** @return iterable<string, array{0: string}> */
    public static function roles(): iterable
    {
        foreach (['reader', 'editor', 'admin', 'supervisor'] as $role) {
            yield $role => [$role];
        }
    }

    private function as(string $role): User
    {
        return $role === 'supervisor' ? $this->supervisorOf($this->person()) : $this->person(Role::from($role));
    }

    #[DataProvider('roles')]
    public function test_seiten(string $role): void
    {
        $this->signIn($this->as($role));
        foreach (self::PAGES as $path => $allowed) {
            $this->get($path)->assertStatus(in_array($role, $allowed, true) ? 200 : 403);
        }
    }

    public function test_ohne_anmeldung_ist_nichts_offen(): void
    {
        foreach (array_keys(self::PAGES) as $path) {
            $this->get($path, ['Accept' => 'text/html'])->assertRedirect('/anmelden');
        }
        $id = (string) Str::uuid7();
        $checked = 0;
        foreach (RouteFacade::getRoutes()->getRoutes() as $route) {
            /** @var Route $route */
            if (str_starts_with($route->uri(), 'api/v1/') && ! str_starts_with((string) $route->getName(), 'eduksx.')) {
                $uri = '/'.str_replace(['{id}', '{month}', '{date}'], [$id, '2027-01', '2027-01-12'], $route->uri());
                $this->json($route->methods()[0], $uri)->assertUnauthorized();
                $checked++;
            }
        }
        $this->assertGreaterThan(50, $checked);
    }

    public function test_schulverwaltung_sieht_keine_einzelnen_zeiten(): void
    {
        $member = $this->person();
        $this->workday($member, '2027-01-11');
        $this->signIn($this->person(Role::Editor));
        $this->get("/team/{$member->id}")->assertForbidden();
        $page = $this->get("/verwaltung/personen/{$member->id}")->assertOk()->viewData('page');
        $this->assertStringNotContainsString('booked_at', (string) json_encode($page));
    }

    public function test_ohne_zweiten_faktor_nur_eigene_zeiten(): void
    {
        $this->signIn($this->person(Role::Admin), false);
        $this->get('/verlauf')->assertOk();
        $this->get('/verwaltung/personen')->assertForbidden();
        $this->get('/admin/benutzer')->assertForbidden();
    }

    public function test_vorgesetzte_sehen_nur_ihr_team(): void
    {
        $member = $this->person();
        $stranger = $this->person();
        $this->signIn($this->supervisorOf($member));
        $this->get("/team/{$member->id}/2027-01")->assertOk();
        $this->get("/team/{$stranger->id}/2027-01")->assertNotFound();
        $this->assertDatabaseHas('security_events', ['action' => 'team.month_viewed']);
    }

    public function test_teamuebersicht_nennt_den_grund_nicht(): void
    {
        $member = $this->person();
        Absence::query()->create(['user_id' => $member->id, 'absence_type_id' => AbsenceType::query()->where('type_key', 'krankheit')->value('id'), 'valid_from' => '2027-01-12', 'valid_until' => '2027-01-14', 'status' => 'recorded', 'remark' => 'geheim']);
        $this->signIn($this->supervisorOf($member));
        $page = (string) json_encode($this->get('/team')->assertOk()->viewData('page'));
        $this->assertStringContainsString('2027-01-14', $page);
        $this->assertStringNotContainsString('Krankheit', $page);
        $this->assertStringNotContainsString('geheim', $page);
    }

    public function test_schulen_sind_getrennt(): void
    {
        $other = Organization::query()->create(['name' => 'Andere Schule']);
        $stranger = User::factory()->withTwoFactor()->create(['organization_id' => $other->id, 'role' => Role::Admin]);
        $person = $this->person();
        $type = AbsenceType::query()->firstOrFail();

        $this->signIn($stranger);
        $this->get("/verwaltung/personen/{$person->id}")->assertNotFound();
        $this->getJson('/api/v1/org/absence-types')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/org/users')->assertOk()->assertJsonCount(1, 'data');
        $this->withHeader('If-Match', '"1"')->putJson("/api/v1/org/absence-types/{$type->id}", ['name' => 'X'])->assertNotFound();
        $this->putJson("/api/v1/org/users/{$person->id}/active", ['is_active' => false])->assertNotFound();
        OrganizationContext::set(null);
        $this->assertTrue($person->fresh()?->isActive());
    }

    /** Zwei Mandanten in derselben Datenbank: Keine Fachtabelle liefert Zeilen der anderen Schule (DB-Standard B1). */
    public function test_jede_fachtabelle_ist_nach_schule_getrennt(): void
    {
        config(['time.demo' => true]);
        $this->artisan('time:demo')->assertSuccessful();
        $own = (string) User::query()->value('organization_id');
        $other = Organization::query()->create(['name' => 'Andere Schule'])->id;
        $models = collect(File::files(app_path('Models')))->map(fn ($file): string => 'App\\Models\\'.$file->getBasename('.php'))->filter(fn (string $class): bool => is_subclass_of($class, TimeModel::class));
        $this->assertGreaterThan(12, $models->count());
        $filled = 0;
        foreach ($models as $model) {
            OrganizationContext::set($own);
            $filled += $model::query()->exists() ? 1 : 0;
            OrganizationContext::set($other);
            $this->assertSame(0, $model::query()->count(), $model);
        }
        $this->assertGreaterThan(8, $filled);
    }

    public function test_gesperrtes_konto_verliert_den_zugang_sofort(): void
    {
        $user = $this->person();
        $this->signIn($user)->get('/verlauf')->assertOk();
        $user->update(['disabled_at' => now()]);
        $this->actingAs($user->fresh() ?? $user)->get('/verlauf', ['Accept' => 'text/html'])->assertRedirect('/anmelden');
    }
}
