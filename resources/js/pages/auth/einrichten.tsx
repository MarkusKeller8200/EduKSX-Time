import { useForm } from '@inertiajs/react';
import { Alert, Button, CopyField, Field, Input } from '@eduksx/ui';
import type { FormEvent } from 'react';
import PasskeyForm from '@/components/passkey-form';
import AuthLayout from '@/layouts/auth-layout';

type Props = {
    account: string;
    /** fehlt in einer offenen Sitzung bis zum Passwort */
    secret: string | null;
    uri: string | null;
    isRequired: boolean;
    needsPassword: boolean;
};

/** Passkey (empfohlen) oder Code einer Authenticator-App einrichten; für Leitung und Verwaltung Pflicht. */
export default function TwoFactorSetup({
    account,
    secret,
    uri,
    isRequired,
    needsPassword,
}: Props) {
    const form = useForm({ code: '' });
    const submit = (event: FormEvent): void => {
        event.preventDefault();
        form.post('/anmelden/einrichten', {
            onFinish: () => form.reset(),
        });
    };

    return (
        <AuthLayout title="Passkey einrichten">
            {isRequired ? (
                <Alert variant="info">
                    Ihre Aufgabe verlangt einen Passkey oder einen Code. Das
                    dauert etwa zwei Minuten.
                </Alert>
            ) : null}
            <section className="flex flex-col gap-3">
                <p>
                    Empfohlen: Mit einem Passkey melden Sie sich künftig ohne
                    Passwort an.
                </p>
                <PasskeyForm needsPassword={needsPassword} />
                {!isRequired ? (
                    <a
                        href={needsPassword ? '/konto' : '/anmelden'}
                        className="w-fit underline underline-offset-4"
                    >
                        Später einrichten
                    </a>
                ) : null}
            </section>
            <h2 className="border-t border-border pt-5 text-lg font-semibold">
                Oder: Code aus einer Authenticator-App
            </h2>
            {secret && uri ? (
                <ol className="flex list-decimal flex-col gap-5 pl-6">
                    <li>
                        <p>
                            In der Authenticator-App (z. B. Microsoft
                            Authenticator, Google Authenticator) ein Konto
                            hinzufügen und diesen Schlüssel eingeben. Typ:
                            zeitbasiert, Konto:{' '}
                            <span className="break-all">{account}</span>
                        </p>
                        <div className="mt-2">
                            <CopyField label="Schlüssel" value={secret} />
                        </div>
                        <p className="mt-2 text-sm">
                            Auf dem Handy:{' '}
                            <a
                                href={uri}
                                className="underline underline-offset-4"
                            >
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
                            <Button type="submit" loading={form.processing}>
                                Bestätigen
                            </Button>
                        </form>
                    </li>
                </ol>
            ) : (
                <StartForm />
            )}
        </AuthLayout>
    );
}

/** In einer offenen Sitzung zeigt erst das Passwort den Schlüssel. */
function StartForm() {
    const form = useForm({ current_password: '' });
    const submit = (event: FormEvent): void => {
        event.preventDefault();
        form.post('/anmelden/einrichten/schluessel', {
            onFinish: () => form.reset(),
        });
    };

    return (
        <form onSubmit={submit} className="flex flex-col gap-4" noValidate>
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
                        form.setData('current_password', e.target.value)
                    }
                />
            </Field>
            <Button
                type="submit"
                variant="outline"
                className="w-fit"
                loading={form.processing}
            >
                Schlüssel anzeigen
            </Button>
        </form>
    );
}
