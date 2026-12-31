import { useForm } from '@inertiajs/react';
import { Button, Field, Input } from '@eduksx/ui';
import type { FormEvent } from 'react';
import PasskeyButton, { follow } from '@/components/passkey-button';
import AuthLayout from '@/layouts/auth-layout';

type Props = {
    account: string;
    hasPasskey: boolean;
    hasTotp: boolean;
    /** Unter der Passkey-Pflicht meldet ein Wiederherstellungscode nie an */
    mayRecover: boolean;
    /** Unter der Pflicht fehlt noch ein brauchbarer Passkey */
    maySetUp: boolean;
};

/** Zweiter Schritt der Anmeldung: Passkey, Code der Authenticator-App oder Wiederherstellungscode. */
export default function Code({
    account,
    hasPasskey,
    hasTotp,
    mayRecover,
    maySetUp,
}: Props) {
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
            {hasTotp || mayRecover ? (
                <form
                    onSubmit={submit}
                    className="flex flex-col gap-4"
                    noValidate
                >
                    <Field
                        label={hasTotp ? 'Code' : 'Wiederherstellungscode'}
                        error={form.errors.code}
                        hint={
                            hasTotp
                                ? `Sechs Ziffern aus der Authenticator-App.${mayRecover ? ' Handy verloren? Dann geht auch ein Wiederherstellungscode.' : ''}`
                                : 'Falls das Gerät mit dem Passkey fehlt.'
                        }
                        required
                    >
                        <Input
                            inputMode={hasTotp ? 'numeric' : 'text'}
                            autoComplete="one-time-code"
                            autoFocus={!hasPasskey}
                            value={form.data.code}
                            onChange={(e) =>
                                form.setData('code', e.target.value)
                            }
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
            ) : null}
            {maySetUp ? (
                <p className="text-sm">
                    <a
                        href="/anmelden/passkey-einrichten"
                        className="underline underline-offset-4"
                    >
                        Neuen Passkey einrichten
                    </a>
                </p>
            ) : !mayRecover ? (
                <p className="text-sm">
                    <a
                        href="/anmelden/passkey-verloren"
                        className="underline underline-offset-4"
                    >
                        Gerät mit dem Passkey verloren?
                    </a>
                </p>
            ) : null}
            <p className="text-sm">
                <a href="/anmelden" className="underline underline-offset-4">
                    Mit einem anderen Konto anmelden
                </a>
            </p>
        </AuthLayout>
    );
}
