import { useForm } from '@inertiajs/react';
import { Button, Field, Input } from '@eduksx/ui';
import type { FormEvent } from 'react';
import PasskeyButton, {
    follow,
    useCanUsePasskeys,
} from '@/components/passkey-button';
import AuthLayout from '@/layouts/auth-layout';

/** Anmeldung mit Passkey oder mit Passwort und zweitem Faktor (KONZEPT-ANMELDUNG §3, §3a). */
export default function Login() {
    const form = useForm({ email: '', password: '' });
    const hasPasskeys = useCanUsePasskeys();
    const submit = (event: FormEvent): void => {
        event.preventDefault();
        form.post('/anmelden', { onFinish: () => form.reset('password') });
    };

    return (
        <AuthLayout title="Anmelden">
            {hasPasskeys ? (
                <>
                    <PasskeyButton path="/anmelden/passkey" onDone={follow}>
                        Mit Passkey anmelden
                    </PasskeyButton>
                    <p className="flex items-center gap-3 text-sm text-muted-foreground before:h-px before:flex-1 before:bg-border after:h-px after:flex-1 after:bg-border">
                        oder mit Passwort
                    </p>
                </>
            ) : null}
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
                <Button
                    type="submit"
                    variant={hasPasskeys ? 'outline' : 'default'}
                    loading={form.processing}
                >
                    Anmelden
                </Button>
            </form>
            <p className="text-sm">
                <a
                    href="/anmelden/passkey-verloren"
                    className="underline underline-offset-4"
                >
                    Gerät mit dem Passkey verloren?
                </a>
            </p>
            <p className="text-sm text-muted-foreground">
                Kein Konto oder Passwort vergessen? Die Administration Ihrer
                Schule schickt Ihnen einen Link zum Setzen des Passworts.
            </p>
        </AuthLayout>
    );
}
