import { useForm } from '@inertiajs/react';
import { Button, Field, Input } from '@eduksx/ui';
import type { FormEvent } from 'react';
import AuthLayout from '@/layouts/auth-layout';

/** Verlorenes Gerät: Link per Mail, der nur mit einem Wiederherstellungscode etwas öffnet (KONZEPT-ANMELDUNG PP3). */
export default function LostPasskey() {
    const form = useForm({ email: '' });
    const submit = (event: FormEvent): void => {
        event.preventDefault();
        form.post('/anmelden/passkey-verloren');
    };

    return (
        <AuthLayout title="Gerät mit dem Passkey verloren">
            <p>
                Haben Sie noch einen Wiederherstellungscode? Dann erhalten Sie
                einen Link per Mail und richten damit einen neuen Passkey ein.
            </p>
            <form onSubmit={submit} className="flex flex-col gap-4" noValidate>
                <Field label="E-Mail" error={form.errors.email} required>
                    <Input
                        type="email"
                        autoComplete="username"
                        value={form.data.email}
                        onChange={(e) => form.setData('email', e.target.value)}
                    />
                </Field>
                <Button type="submit" loading={form.processing}>
                    Link anfordern
                </Button>
            </form>
            <p className="text-sm text-muted-foreground">
                Keinen Code mehr? Bitte melden Sie sich bei der Administration
                Ihrer Schule. Sie setzt den Zugang zurück. Einen gestohlenen
                Passkey entfernen Sie nach der Anmeldung unter «Konto».
            </p>
            <p className="text-sm">
                <a href="/anmelden" className="underline underline-offset-4">
                    Zurück zur Anmeldung
                </a>
            </p>
        </AuthLayout>
    );
}
