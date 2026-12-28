import { useForm } from '@inertiajs/react';
import { Button, Field, Input } from '@eduksx/ui';
import type { FormEvent } from 'react';
import AuthLayout from '@/layouts/auth-layout';

const INSTALLATION_KEY = 'eduksx-time:installation';

/** Dieses Gerät fürs Stempeln verbinden (TI4): Es darf danach stempeln und den heutigen Tag zeigen, sonst nichts. */
export default function ConnectDevice({
    days,
    months,
}: {
    days: number;
    months: number;
}) {
    const form = useForm({ installation_id: '', label: suggestLabel() });
    const submit = (event: FormEvent): void => {
        event.preventDefault();
        form.transform((data) => ({
            ...data,
            installation_id: installationId(),
        }));
        form.post('/geraete/verbinden');
    };

    return (
        <AuthLayout title="Dieses Gerät verbinden">
            <p>
                Danach stempeln Sie auf diesem Gerät mit einem Tipp, auch ohne
                Verbindung und ohne sich neu anzumelden.
            </p>
            <ul className="list-disc space-y-1 pl-6 text-sm text-muted-foreground">
                <li>
                    Das Gerät zeigt nur Ihren heutigen Tag. Monat, Abwesenheiten
                    und Team brauchen weiterhin die Anmeldung.
                </li>
                <li>
                    Die Verbindung läuft nach {days} Tagen ohne Stempeln ab,
                    spätestens nach {months} Monaten. Dann melden Sie sich neu
                    an. Trennen können Sie sie jederzeit unter «Konto».
                </li>
                <li>
                    Bitte nur eigene Geräte verbinden, keine gemeinsam
                    benutzten.
                </li>
            </ul>
            <form onSubmit={submit} className="flex flex-col gap-4" noValidate>
                <Field
                    label="Name des Geräts"
                    error={form.errors.label ?? form.errors.installation_id}
                    hint="Damit Sie es unter «Konto» wiedererkennen"
                    required
                >
                    <Input
                        maxLength={40}
                        value={form.data.label}
                        onChange={(e) => form.setData('label', e.target.value)}
                    />
                </Field>
                <Button type="submit" loading={form.processing}>
                    Gerät verbinden
                </Button>
            </form>
            <p className="text-sm">
                <a href="/stempeln" className="underline underline-offset-4">
                    Ohne Verbinden stempeln
                </a>
            </p>
        </AuthLayout>
    );
}

/** Zufällige Kennung dieser Installation: Erneutes Verbinden ersetzt die alte Verbindung. */
function installationId(): string {
    try {
        const stored = localStorage.getItem(INSTALLATION_KEY);
        if (stored) {
            return stored;
        }
        const id = crypto.randomUUID();
        localStorage.setItem(INSTALLATION_KEY, id);

        return id;
    } catch {
        return crypto.randomUUID();
    }
}

function suggestLabel(): string {
    const agent = navigator.userAgent;
    const device = /iphone/i.test(agent)
        ? 'iPhone'
        : /ipad/i.test(agent)
          ? 'iPad'
          : /android/i.test(agent)
            ? 'Android-Handy'
            : /windows/i.test(agent)
              ? 'Windows-Computer'
              : /mac/i.test(agent)
                ? 'Mac'
                : 'Gerät';

    return `Mein ${device}`;
}
