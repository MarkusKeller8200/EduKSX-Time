import { useForm } from '@inertiajs/react';
import { Alert, Button, CopyField, Field, Input } from '@eduksx/ui';
import type { FormEvent } from 'react';
import AuthLayout from '@/layouts/auth-layout';

type Props = {
    account: string;
    secret: string;
    uri: string;
    isRequired: boolean;
    needsPassword: boolean;
};

/** Zweiten Faktor (TOTP) einrichten; für Leitung und Verwaltung Pflicht. */
export default function TwoFactorSetup({
    account,
    secret,
    uri,
    isRequired,
    needsPassword,
}: Props) {
    const form = useForm({ code: '', current_password: '' });
    const submit = (event: FormEvent): void => {
        event.preventDefault();
        form.post('/anmelden/einrichten', {
            onFinish: () => form.reset(),
        });
    };

    return (
        <AuthLayout title="Zweiten Faktor einrichten">
            {isRequired ? (
                <Alert variant="info">
                    Ihre Aufgabe verlangt einen zweiten Faktor. Das dauert etwa
                    zwei Minuten.
                </Alert>
            ) : null}
            <ol className="flex list-decimal flex-col gap-5 pl-6">
                <li>
                    <p>
                        In der Authenticator-App (z. B. Microsoft Authenticator,
                        Google Authenticator) ein Konto hinzufügen und diesen
                        Schlüssel eingeben. Typ: zeitbasiert, Konto:{' '}
                        <span className="break-all">{account}</span>
                    </p>
                    <div className="mt-2">
                        <CopyField label="Schlüssel" value={secret} />
                    </div>
                    <p className="mt-2 text-sm">
                        Auf dem Handy:{' '}
                        <a href={uri} className="underline underline-offset-4">
                            in der Authenticator-App öffnen
                        </a>
                    </p>
                </li>
                <li>
                    <form
                        onSubmit={submit}
                        className="flex flex-col gap-4"
                        noValidate
                    >
                        <Field
                            label="Sechsstelliger Code aus der App"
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
                        {needsPassword ? (
                            <Field
                                label="Ihr Passwort"
                                error={form.errors.current_password}
                                required
                            >
                                <Input
                                    type="password"
                                    autoComplete="current-password"
                                    value={form.data.current_password}
                                    onChange={(e) =>
                                        form.setData(
                                            'current_password',
                                            e.target.value,
                                        )
                                    }
                                />
                            </Field>
                        ) : null}
                        <Button type="submit" loading={form.processing}>
                            Bestätigen
                        </Button>
                    </form>
                </li>
            </ol>
        </AuthLayout>
    );
}
