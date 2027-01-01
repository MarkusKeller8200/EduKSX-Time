<?php

namespace App\Http\Controllers\Auth;

use Closure;
use EduKSX\Core\Auth\PasskeyFailed;
use EduKSX\Core\Problem\ProblemException;
use Illuminate\Http\Request;

/** Antwort des Geräts lesen und Fehler von eduksx/core ohne Einzelheiten weitergeben. */
trait HandlesPasskeys
{
    /** Antwort des Geräts als JSON für eduksx/core. */
    private function credential(Request $request): string
    {
        return json_encode($request->validate(['credential' => ['required', 'array']])['credential'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    }

    /**
     * Nur was die Person selbst beheben kann, steht im Text.
     *
     * @template T
     *
     * @param  Closure(): T  $step
     * @return T
     */
    private function guarded(Closure $step): mixed
    {
        try {
            return $step();
        } catch (PasskeyFailed $e) {
            [$status, $text] = match ($e->reason) {
                'last_factor' => [409, 'Diesen Passkey brauchen Sie für die Anmeldung. Richten Sie zuerst einen anderen ein.'],
                'already_registered' => [409, 'Dieses Gerät hat schon einen Passkey für Ihr Konto.'],
                'label' => [422, 'Bitte eine Bezeichnung mit höchstens 40 Zeichen eingeben.'],
                'unavailable' => [503, 'Passkeys sind hier nicht verfügbar.'],
                default => [422, 'Das hat mit diesem Passkey nicht geklappt. Bitte nochmals versuchen oder einen anderen Weg wählen.'],
            };

            throw new ProblemException($status, 'passkey_'.($status === 422 ? 'failed' : $e->reason), $text);
        }
    }
}
