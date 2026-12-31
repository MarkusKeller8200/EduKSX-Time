<?php

namespace App\Http\Controllers\Api;

use App\Auth\FactorResets;
use App\Auth\PasskeyDuty;
use App\Http\Controllers\Controller;
use App\Support\InstanceSettings;
use EduKSX\Core\Accounts\PasskeyRequirement;
use EduKSX\Core\Auth\StepUp;
use EduKSX\Core\Problem\ProblemException;
use EduKSX\Core\Settings\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** Angaben der Betreiberin (Impressum) und Passkey-Pflicht ändern. */
class SettingsController extends Controller
{
    public function show(): JsonResponse
    {
        return $this->json(InstanceSettings::imprint());
    }

    /**
     * Passkey-Pflicht ein- oder ausschalten (KONZEPT-ANMELDUNG §3d PP1, PP8). Der Core prüft Rolle, frische Bestätigung und
     * Voraussetzungen; ohne Mailserver kämen die Links zum Einrichten nie an, darum prüft das Modul ihn zuerst.
     */
    public function setPasskeyRequirement(Request $request, PasskeyRequirement $requirement): JsonResponse
    {
        $isOn = (bool) $request->validate(['is_on' => ['required', 'boolean']])['is_on'];
        if ($isOn && ! FactorResets::byMail()) {
            throw new ProblemException(409, 'mail_missing', 'Zuerst braucht es den Mailserver und eine Funktionsadresse (EDUKSX_ACCOUNT_CONTACT): Ohne sie erhält niemand den Link zum Einrichten.');
        }
        if (! $isOn && ! StepUp::isFreshWithPasskey($request)) {
            throw new ProblemException(423, 'step_up_required', 'Bitte mit Ihrem Passkey bestätigen, dass Sie es sind.');
        }
        try {
            $isOn ? $requirement->enable($request) : $requirement->disable($request);
        } catch (ValidationException $e) {
            throw new ProblemException(409, 'requirement_refused', $e->validator->errors()->first());
        }

        return $this->json(['is_on' => PasskeyDuty::isOn()]);
    }

    public function update(Request $request, Settings $settings): JsonResponse
    {
        $data = $request->validate(array_fill_keys(['operator', 'address', 'contact', 'privacy_contact'], ['present', 'nullable', 'string', 'max:300']));
        $settings->set(collect($data)->mapWithKeys(fn (?string $value, string $field): array => ["imprint.{$field}" => $value ?? ''])->all(), $this->me()->id);

        return $this->json(InstanceSettings::imprint());
    }
}
