import { useForm } from '@inertiajs/react';
import { Button, Field, Input } from '@eduksx/ui';
import type { FormEvent } from 'react';
import PasskeyButton, { follow } from '@/components/passkey-button';
import AuthLayout from '@/layouts/auth-layout';

type Props = { account: string; hasPasskey: boolean; hasTotp: boolean };

/** Zweiter Schritt der Anmeldung: Passkey, Code der Authenticator-App oder Wiederherstellungscode. */
export default function Code({ account, hasPasskey, hasTotp }: Props) {
    const form = useForm({ code: '' });
    const submit = (event: FormEvent): void => {
        event.preventDefault();
        form.post('/anmelden/code', { onFinish: () => form.reset('code') });
    };

    return (
        <AuthLayout title="Anmeldung bestätigen">
            <p>
                Für das Konto <strong className="break-all">{account}</strong>
            </p>
            {hasPasskey ? (
                <PasskeyButton path="/anmelden/code/passkey" onDone={follow}>
                    Mit Passkey bestätigen
                </PasskeyButton>
            ) : null}
            <form onSubmit={submit} className="flex flex-col gap-4" noValidate>
                <Field
                    label={hasTotp ? 'Code' : 'Wiederherstellungscode'}
                    error={form.errors.code}
                    hint={
                        hasTotp
                            ? 'Sechs Ziffern aus der Authenticator-App. Handy verloren? Dann geht auch ein Wiederherstellungscode.'
                            : 'Falls das Gerät mit dem Passkey fehlt.'
                    }
                    required
                >
                    <Input
                        inputMode={hasTotp ? 'numeric' : 'text'}
                        autoComplete="one-time-code"
                        autoFocus={!hasPasskey}
                        value={form.data.code}
                        onChange={(e) => form.setData('code', e.target.value)}
                    />
                </Field>
                <Button
                    type="submit"
                    variant={hasPasskey ? 'outline' : 'default'}
                    loading={form.processing}
                >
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
