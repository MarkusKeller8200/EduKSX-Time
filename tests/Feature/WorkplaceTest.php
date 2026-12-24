<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Workplace;

final class WorkplaceTest extends TimeTestCase
{
    /** @return array<string, mixed> */
    private function input(string $name = 'Schulhaus Muster'): array
    {
        return ['name' => $name, 'latitude' => 47.376888, 'longitude' => 8.541694, 'radius_meters' => 150, 'is_active' => true];
    }

    public function test_verwaltung_pflegt_arbeitsorte_und_die_app_kennt_sie(): void
    {
        $this->signIn($this->person(Role::Editor));
        $created = $this->postJson('/api/v1/org/workplaces', $this->input())->assertCreated()->assertJsonPath('latitude', 47.376888)->assertJsonPath('longitude', 8.541694);
        $this->postJson('/api/v1/org/workplaces', $this->input())->assertUnprocessable();
        $this->getJson('/api/v1/me/status')->assertOk()->assertJsonPath('workplaces.0.name', 'Schulhaus Muster');
        $url = '/api/v1/org/workplaces/'.$created->json('id');
        $etag = ['If-Match' => (string) $created->headers->get('ETag')];
        $updated = $this->putJson($url, [...$this->input(), 'is_active' => false], $etag)->assertOk();
        $this->getJson('/api/v1/me/status')->assertOk()->assertJsonPath('workplaces', []);
        $this->deleteJson($url, [], ['If-Match' => (string) $updated->headers->get('ETag')])->assertNoContent();
        $this->assertSame(0, Workplace::query()->count());
    }

    public function test_grenzen(): void
    {
        $this->signIn($this->person(Role::Editor));
        foreach ([['latitude' => 91], ['longitude' => -181], ['radius_meters' => 49], ['radius_meters' => 1001], ['name' => '']] as $wrong) {
            $this->postJson('/api/v1/org/workplaces', [...$this->input(), ...$wrong])->assertUnprocessable();
        }
    }

    public function test_mitarbeitende_aendern_nichts(): void
    {
        $this->signIn($this->person());
        $this->postJson('/api/v1/org/workplaces', $this->input())->assertForbidden();
    }

    public function test_standort_nur_auf_zwei_seiten_erlaubt(): void
    {
        $this->assertStringContainsString('geolocation=(self)', (string) $this->get('/stempeln')->headers->get('Permissions-Policy'));
        $this->signIn($this->person(Role::Editor));
        $this->assertStringContainsString('geolocation=(self)', (string) $this->get('/verwaltung/arbeitsorte')->headers->get('Permissions-Policy'));
        $this->assertStringContainsString('geolocation=()', (string) $this->get('/verwaltung/regeln')->headers->get('Permissions-Policy'));
    }
}
