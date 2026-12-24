import { useForm } from '@inertiajs/react';
import { Button, Field, Input } from '@eduksx/ui';
import type { FormEvent } from 'react';
import AuthLayout from '@/layouts/auth-layout';

/** Zweiter Schritt der Anmeldung: Code der Authenticator-App oder Wiederherstellungscode. */
export default function Code({ account }: { account: string }) {
    const form = useForm({ code: '' });
    const submit = (event: FormEvent): void => {
        event.preventDefault();
        form.post('/anmelden/code', { onFinish: () => form.reset('code') });
    };

    return (
        <AuthLayout title="Code eingeben">
            <p>
                Bitte den sechsstelligen Code aus der Authenticator-App für{' '}
                <strong className="break-all">{account}</strong> eingeben.
            </p>
            <form onSubmit={submit} className="flex flex-col gap-4" noValidate>
                <Field
                    label="Code"
                    error={form.errors.code}
                    hint="Handy verloren? Dann geht auch ein Wiederherstellungscode."
                    required
                >
                    <Input
                        inputMode="numeric"
                        autoComplete="one-time-code"
                        autoFocus
                        value={form.data.code}
                        onChange={(e) => form.setData('code', e.target.value)}
                    />
                </Field>
                <Button type="submit" loading={form.processing}>
                    Weiter
                </Button>
            </form>
            <p className="text-sm">
                <a href="/anmelden" className="underline underline-offset-4">
                    Mit einem anderen Konto anmelden
                </a>
            </p>
        </AuthLayout>
    );
}
