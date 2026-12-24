import { useForm } from '@inertiajs/react';
import { Button, Field, Input } from '@eduksx/ui';
import type { FormEvent } from 'react';
import AuthLayout from '@/layouts/auth-layout';

/** Anmeldung mit lokalem Konto; Leitung und Verwaltung bestätigen danach mit einem Code (KONZEPT-ANMELDUNG §3). */
export default function Login() {
    const form = useForm({ email: '', password: '' });
    const submit = (event: FormEvent): void => {
        event.preventDefault();
        form.post('/anmelden', { onFinish: () => form.reset('password') });
    };

    return (
        <AuthLayout title="Anmelden">
            <form onSubmit={submit} className="flex flex-col gap-4" noValidate>
                <Field label="E-Mail" error={form.errors.email} required>
                    <Input
                        type="email"
                        autoComplete="username"
                        autoFocus
                        value={form.data.email}
                        onChange={(e) => form.setData('email', e.target.value)}
                    />
                </Field>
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
                <Button type="submit" loading={form.processing}>
                    Anmelden
                </Button>
            </form>
            <p className="text-sm text-muted-foreground">
                Kein Konto oder Passwort vergessen? Die Administration Ihrer
                Schule schickt Ihnen einen Link zum Setzen des Passworts.
            </p>
        </AuthLayout>
    );
}
