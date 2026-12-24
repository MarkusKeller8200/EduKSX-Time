import { useForm } from '@inertiajs/react';
import { Button, Field, Input } from '@eduksx/ui';
import type { FormEvent } from 'react';
import AuthLayout from '@/layouts/auth-layout';

type Props = { account: string; action: string; minimum: number };

/** Passwort setzen über den Einrichtungslink. */
export default function SetPassword({ account, action, minimum }: Props) {
    const form = useForm({ password: '', password_confirmation: '' });
    const submit = (event: FormEvent): void => {
        event.preventDefault();
        form.post(action, { onFinish: () => form.reset() });
    };

    return (
        <AuthLayout title="Passwort setzen">
            <p>
                Für das Konto <strong className="break-all">{account}</strong>
            </p>
            <form onSubmit={submit} className="flex flex-col gap-4" noValidate>
                {/* Kontoname für den Passwortmanager */}
                <input
                    type="text"
                    autoComplete="username"
                    value={account}
                    readOnly
                    hidden
                />
                <Field
                    label="Neues Passwort"
                    error={form.errors.password}
                    hint={`Mindestens ${minimum} Zeichen. Mehrere Wörter hintereinander sind gut zu merken und sicher.`}
                    required
                >
                    <Input
                        type="password"
                        autoComplete="new-password"
                        value={form.data.password}
                        onChange={(e) =>
                            form.setData('password', e.target.value)
                        }
                    />
                </Field>
                <Field label="Passwort wiederholen" required>
                    <Input
                        type="password"
                        autoComplete="new-password"
                        value={form.data.password_confirmation}
                        onChange={(e) =>
                            form.setData(
                                'password_confirmation',
                                e.target.value,
                            )
                        }
                    />
                </Field>
                <Button type="submit" loading={form.processing}>
                    Passwort setzen
                </Button>
            </form>
        </AuthLayout>
    );
}
