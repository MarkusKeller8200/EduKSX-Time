import { Alert, buttonClasses } from '@eduksx/ui';
import AuthLayout from '@/layouts/auth-layout';

/** Wiederherstellungscodes: nur einmal sichtbar. */
export default function RecoveryCodes({ codes }: { codes: string[] }) {
    return (
        <AuthLayout title="Wiederherstellungscodes">
            <Alert variant="warning">
                Diese Codes sehen Sie nur jetzt. Bitte an einem sicheren Ort
                aufbewahren, z. B. im Passwortmanager. Jeder gilt einmal,
                zusammen mit Ihrem Passwort, wenn das Gerät fehlt.
            </Alert>
            <ul
                className="grid grid-cols-2 gap-2 rounded-lg border border-border bg-card p-4 font-mono"
                translate="no"
            >
                {codes.map((code) => (
                    <li key={code}>{code}</li>
                ))}
            </ul>
            <a href="/stempeln" className={buttonClasses({})}>
                Codes sind aufbewahrt, weiter
            </a>
        </AuthLayout>
    );
}
