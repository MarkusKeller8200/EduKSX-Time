import { useForm } from '@inertiajs/react';
import { Button, Field, Input } from '@eduksx/ui';
import type { FormEvent } from 'react';
import AuthLayout from '@/layouts/auth-layout';

type Props = { action: string; needs: 'password' | 'recovery_code' };

/** Seite hinter dem Link aus der Mail: Erst zusammen mit Passwort oder Wiederherstellungscode öffnet er etwas. */
export default function PasskeyLink({ action, needs }: Props) {
    const form = useForm({ secret: '' });
    const isCode = needs === 'recovery_code';
    const submit = (event: FormEvent): void => {
        event.preventDefault();
        form.post(action, { onFinish: () => form.reset() });
    };

    return (
        <AuthLayout title="Passkey einrichten">
            <p>
                {isCode
                    ? 'Mit einem Ihrer Wiederherstellungscodes richten Sie einen neuen Passkey ein. Der Code gilt danach nicht mehr.'
                    : 'Mit Ihrem Passwort richten Sie den Passkey ein, am besten auf dem Gerät, mit dem Sie sich künftig anmelden.'}
            </p>
            <form onSubmit={submit} className="flex flex-col gap-4" noValidate>
                <Field
                    label={isCode ? 'Wiederherstellungscode' : 'Passwort'}
                    error={form.errors.secret}
                    required
                >
                    <Input
                        type={isCode ? 'text' : 'password'}
                        autoComplete={isCode ? 'off' : 'current-password'}
                        autoCapitalize="none"
                        spellCheck={false}
                        value={form.data.secret}
                        onChange={(e) => form.setData('secret', e.target.value)}
                    />
                </Field>
                <Button type="submit" loading={form.processing}>
                    Weiter
                </Button>
            </form>
        </AuthLayout>
    );
}
