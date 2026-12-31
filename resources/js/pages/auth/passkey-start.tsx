import { useForm } from '@inertiajs/react';
import { Alert, Button, Field, Input } from '@eduksx/ui';
import type { FormEvent } from 'react';
import AuthLayout from '@/layouts/auth-layout';

type Props = {
    account: string;
    /** Schon vor der Pflicht eingerichtete Authenticator-App: Ihr Code ersetzt den Link per Mail */
    needsCode: boolean;
};

/** Ersten Passkey beginnen: mit Passwort und Code oder mit einem Link per Mail. */
export default function StartPasskey({ account, needsCode }: Props) {
    const form = useForm({ password: '', code: '' });
    const submit = (event: FormEvent): void => {
        event.preventDefault();
        form.post('/anmelden/passkey-einrichten', {
            onFinish: () => form.reset(),
        });
    };

    return (
        <AuthLayout title="Passkey einrichten">
            <Alert variant="info">
                Ihre Schule verlangt einen Passkey für die Anmeldung. Das dauert
                etwa zwei Minuten.
            </Alert>
            <p>
                Für das Konto <strong className="break-all">{account}</strong>.{' '}
                {needsCode
                    ? 'Bitte bestätigen Sie zuerst, dass Sie es sind.'
                    : 'Nach dem Passwort erhalten Sie einen Link per Mail. Öffnen Sie ihn auf dem Gerät, mit dem Sie sich künftig anmelden.'}
            </p>
            <form onSubmit={submit} className="flex flex-col gap-4" noValidate>
                <Field label="Passwort" error={form.errors.password} required>
                    <Input
                        type="password"
                        autoComplete="current-password"
                        value={form.data.password}
                        onChange={(e) =>
                            form.setData('password', e.target.value)
                        }
                    />
                </Field>
                {needsCode ? (
                    <Field
                        label="Code"
                        hint="Sechs Ziffern aus der Authenticator-App."
                        error={form.errors.code}
                        required
                    >
                        <Input
                            inputMode="numeric"
                            autoComplete="one-time-code"
                            value={form.data.code}
                            onChange={(e) =>
                                form.setData('code', e.target.value)
                            }
                        />
                    </Field>
                ) : null}
                <Button type="submit" loading={form.processing}>
                    {needsCode ? 'Weiter' : 'Link per Mail anfordern'}
                </Button>
            </form>
        </AuthLayout>
    );
}
