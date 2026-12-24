<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\InstanceSettings;
use EduKSX\Core\Settings\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Angaben der Betreiberin (Impressum) ändern. */
class SettingsController extends Controller
{
    public function show(): JsonResponse
    {
        return $this->json(InstanceSettings::imprint());
    }

    public function update(Request $request, Settings $settings): JsonResponse
    {
        $data = $request->validate(array_fill_keys(['operator', 'address', 'contact', 'privacy_contact'], ['present', 'nullable', 'string', 'max:300']));
        $settings->set(collect($data)->mapWithKeys(fn (?string $value, string $field): array => ["imprint.{$field}" => $value ?? ''])->all(), $this->me()->id);

        return $this->json(InstanceSettings::imprint());
    }
}
