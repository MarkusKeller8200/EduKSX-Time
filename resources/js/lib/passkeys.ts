import { api } from '@/lib/api';
import type { ApiResult } from '@/lib/api';

/**
 * Passkeys im Browser (WebAuthn). Der Server gibt die Aufgabe als JSON aus, das Gerät antwortet nach PIN, Finger oder
 * Gesicht. Biometrische Daten bleiben auf dem Gerät.
 */

/** Nur mit HTTPS oder auf localhost und mit einem aktuellen Browser. */
export const canUsePasskeys = (): boolean =>
    typeof window !== 'undefined' &&
    typeof window.PublicKeyCredential === 'function' &&
    typeof window.PublicKeyCredential.parseRequestOptionsFromJSON ===
        'function' &&
    typeof window.PublicKeyCredential.parseCreationOptionsFromJSON ===
        'function';

const failure = (detail: string): ApiResult<never> => ({
    ok: false,
    status: 0,
    data: null,
    detail,
    code: 'passkey_device',
    errors: {},
});

/** Meldung zu einem Fehler des Geräts; Abbrechen ist kein Fehler der Person. */
export function deviceMessage(error: unknown): string {
    const name = error instanceof Error ? error.name : '';
    switch (name) {
        case 'InvalidStateError':
            return 'Dieses Gerät hat schon einen Passkey für Ihr Konto.';
        case 'NotSupportedError':
            return 'Dieses Gerät kann keinen passenden Passkey anlegen.';
        case 'SecurityError':
            return 'Passkeys gehen nur unter der richtigen Adresse der Anwendung.';
        default:
            return 'Abgebrochen oder zu lange gewartet. Bitte nochmals versuchen.';
    }
}

/** Mit einem Passkey antworten: anmelden, zweiter Faktor oder heikle Aktion bestätigen. */
export async function answerWithPasskey<T>(
    path: string,
): Promise<ApiResult<T>> {
    const options = await api<PublicKeyCredentialRequestOptionsJSON>(
        'POST',
        `${path}/optionen`,
    );
    if (!options.ok || !options.data) {
        return options as ApiResult<never>;
    }
    try {
        const credential = await navigator.credentials.get({
            publicKey: PublicKeyCredential.parseRequestOptionsFromJSON(
                options.data,
            ),
        });

        return await api<T>('POST', path, {
            credential: (credential as PublicKeyCredential).toJSON(),
        });
    } catch (error) {
        return failure(deviceMessage(error));
    }
}

/** Neuen Passkey anlegen; `options` stammt vom Server und gilt fünf Minuten. */
export async function createPasskey(
    options: PublicKeyCredentialCreationOptionsJSON,
): Promise<
    { credential: unknown; error: null } | { credential: null; error: string }
> {
    try {
        const credential = await navigator.credentials.create({
            publicKey:
                PublicKeyCredential.parseCreationOptionsFromJSON(options),
        });

        return {
            credential: (credential as PublicKeyCredential).toJSON(),
            error: null,
        };
    } catch (error) {
        return { credential: null, error: deviceMessage(error) };
    }
}
