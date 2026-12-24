<?php

namespace Tests\Feature;

use App\Data\TimeTables;
use EduKSX\Core\Data\Purposes;
use EduKSX\Core\Testing\AssertsConformance;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Konformitätstest der EduKSX-Plattform (DB-Standard E5, API-Standard D8). */
final class ConformanceTest extends TestCase
{
    use AssertsConformance, RefreshDatabase;

    public function test_datenbank(): void
    {
        $this->assertDatabaseConforms();
        $this->assertRequiredColumnsConform();
    }

    public function test_beschreibungen_und_datenklassen(): void
    {
        $this->assertDescriptionsComplete();
        $this->assertDataClassesComplete();
        $this->assertClassificationConforms();
        $this->assertSame(['missing' => [], 'duplicate' => []], Purposes::problems(array_keys(TimeTables::all())));
    }

    public function test_api(): void
    {
        $this->assertApiBasicsConform();
        $this->assertOpenApiConforms(base_path('openapi/time-v1.json'));
    }

    public function test_plattform(): void
    {
        $this->assertPlatformEndpointsConform();
    }

    public function test_protokoll_maskiert_personendaten(): void
    {
        $this->assertLoggingMasksPersonalData();
    }

    public function test_protokoll_im_container_maskiert_personendaten(): void
    {
        $this->assertLoggingMasksPersonalData('stderr');
    }

    public function test_rollen(): void
    {
        $this->assertRolesConform();
    }

    public function test_postman_sammlung_enthaelt_jede_operation(): void
    {
        $spec = json_decode((string) file_get_contents(base_path('openapi/time-v1.json')), true);
        $items = $this->get('/api/postman.json')->assertOk()->json('item');
        $this->assertSame(array_sum(array_map(count(...), $spec['paths'])), array_sum(array_map(fn (array $folder): int => count($folder['item']), $items)));
    }
}
