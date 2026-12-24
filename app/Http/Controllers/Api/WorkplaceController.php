<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Present;
use App\Models\Workplace;
use App\Support\Organization;
use EduKSX\Core\Http\CursorPagination;
use EduKSX\Core\Http\ETag;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Arbeitsorte der Schule (TIM-F-19): Orte, nie Standorte von Personen. */
class WorkplaceController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        return $this->json(CursorPagination::paginate(Workplace::query(), $request, ['name'], 'name', Present::workplace(...)));
    }

    public function store(Request $request): JsonResponse
    {
        $workplace = Workplace::query()->create($this->validated($request));

        return $this->json(Present::workplace($workplace), 201, $workplace);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $workplace = Workplace::query()->findOrFail($id);
        ETag::requireMatch($request, $workplace);
        $workplace->update($this->validated($request, $workplace));

        return $this->json(Present::workplace($workplace), 200, $workplace);
    }

    public function destroy(Request $request, string $id): JsonResponse
    {
        $workplace = Workplace::query()->findOrFail($id);
        ETag::requireMatch($request, $workplace);
        $workplace->delete();

        return $this->noContent();
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?Workplace $workplace = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80', Rule::unique('workplaces', 'name')->where('organization_id', Organization::id())->ignore($workplace?->id)],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'radius_meters' => ['required', 'integer', 'between:50,1000'],
            'is_active' => ['required', 'boolean'],
        ]);

        return [
            'name' => $data['name'],
            'latitude_e6' => (int) round((float) $data['latitude'] * 1_000_000),
            'longitude_e6' => (int) round((float) $data['longitude'] * 1_000_000),
            'radius_meters' => (int) $data['radius_meters'],
            'is_active' => (bool) $data['is_active'],
        ];
    }
}
