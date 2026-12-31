import { useForm } from '@inertiajs/react';
import { Button, Field, Input } from '@eduksx/ui';
import type { FormEvent } from 'react';
import AuthLayout from '@/layouts/auth-layout';

/** Seite hinter dem Link aus der Mail: Der persönlich übergebene Code öffnet das Einrichten des neuen Faktors. */
export default function ResetFactor({ action }: { action: string }) {
    const form = useForm({ code: '' });
    const submit = (event: FormEvent): void => {
        event.preventDefault();
        form.post(action);
    };

    return (
        <AuthLayout title="Zweiten Faktor neu einrichten">
            <p>
                Den Code haben Sie persönlich von der Administration erhalten.
                Danach richten Sie gleich einen Passkey oder die
                Authenticator-App ein, am besten mit dem Handy zur Hand.
            </p>
            <form onSubmit={submit} className="flex flex-col gap-4" noValidate>
                <Field
                    label="Code der Administration"
                    hint="Kein Code erhalten? Bitte dort nachfragen. Eine Mail mit dem Code gibt es nicht."
                    error={form.errors.code}
                    required
                >
                    <Input
                        autoComplete="off"
                        autoCapitalize="none"
                        spellCheck={false}
                        value={form.data.code}
                        onChange={(e) => form.setData('code', e.target.value)}
                    />
                </Field>
                <Button type="submit" loading={form.processing}>
                    Weiter
                </Button>
            </form>
        </AuthLayout>
    );
}
