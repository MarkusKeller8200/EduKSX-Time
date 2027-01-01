import { Alert, buttonClasses } from '@eduksx/ui';
import AuthLayout from '@/layouts/auth-layout';

/** Wiederherstellungscodes: nur einmal sichtbar. */
export default function RecoveryCodes({
    codes,
    isSignInNext = false,
}: {
    codes: string[];
    /** Unter der Passkey-Pflicht folgt die Anmeldung mit dem neuen Passkey */
    isSignInNext?: boolean;
}) {
    return (
        <AuthLayout title="Wiederherstellungscodes">
            <Alert variant="warning">
                Diese Codes sehen Sie nur jetzt. Bitte an einem sicheren Ort
                aufbewahren, z. B. im Passwortmanager.{' '}
                {isSignInNext
                    ? 'Fehlt das Gerät, richten Sie damit und mit einem Link aus Ihrer Mail einen neuen Passkey ein. Jeder gilt einmal.'
                    : 'Jeder gilt einmal, zusammen mit Ihrem Passwort, wenn das Gerät fehlt.'}
            </Alert>
            <ul
                className="grid grid-cols-2 gap-2 rounded-lg border border-border bg-card p-4 font-mono"
                translate="no"
            >
                {codes.map((code) => (
                    <li key={code}>{code}</li>
                ))}
            </ul>
            <a
                href={isSignInNext ? '/anmelden' : '/stempeln'}
                className={buttonClasses({})}
            >
                {isSignInNext
                    ? 'Codes sind aufbewahrt, jetzt anmelden'
                    : 'Codes sind aufbewahrt, weiter'}
            </a>
        </AuthLayout>
    );
}
