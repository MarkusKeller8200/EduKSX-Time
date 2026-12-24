import { Alert, Button, Field, Input } from '@eduksx/ui';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { useSend } from '@/components/action-provider';
import { follow, useCanUsePasskeys } from '@/components/passkey-button';
import { createPasskey } from '@/lib/passkeys';

const PATH = '/anmelden/einrichten/passkey';

/** Passkey einrichten: Bezeichnung, bei Bedarf das Passwort, danach fragt das Gerät. */
export default function PasskeyForm({
    needsPassword,
}: {
    needsPassword: boolean;
}) {
    const send = useSend();
    const isPossible = useCanUsePasskeys();
    const [label, setLabel] = useState('');
    const [password, setPassword] = useState('');
    const [isBusy, setIsBusy] = useState(false);
    const [error, setError] = useState('');
    const [errors, setErrors] = useState<Record<string, string>>({});
    const submit = async (event: FormEvent): Promise<void> => {
        event.preventDefault();
        setError('');
        setErrors({});
        if (label.trim() === '') {
            setErrors({ label: 'Bitte eine Bezeichnung eingeben.' });

            return;
        }
        setIsBusy(true);
        await create();
        setIsBusy(false);
    };
    const create = async (): Promise<void> => {
        const options = await send<PublicKeyCredentialCreationOptionsJSON>(
            'POST',
            `${PATH}/optionen`,
            needsPassword ? { current_password: password } : {},
        );
        if (!options.ok || !options.data) {
            setErrors(options.errors);
            setError(options.errors.current_password ? '' : options.detail);

            return;
        }
        const created = await createPasskey(options.data);
        if (created.error !== null) {
            setError(created.error);

            return;
        }
        const saved = await send<{ redirect: string }>('POST', PATH, {
            credential: created.credential,
            label,
        });
        if (saved.ok) {
            follow(saved.data);
        } else {
            setErrors(saved.errors);
            setError(saved.errors.label ? '' : saved.detail);
        }
    };

    if (!isPossible) {
        return (
            <Alert variant="info">
                Dieser Browser kann hier keine Passkeys. Nötig sind eine sichere
                Adresse (https) und ein aktueller Browser.
            </Alert>
        );
    }

    return (
        <form
            onSubmit={(event) => void submit(event)}
            className="flex max-w-md flex-col gap-4"
            noValidate
        >
            <ul className="flex list-disc flex-col gap-1 pl-5 text-sm">
                <li>
                    Sie bestätigen mit PIN, Finger oder Gesicht. Diese Daten
                    bleiben auf Ihrem Gerät.
                </li>
                <li>
                    Bitte nicht auf einem gemeinsam genutzten Computer
                    einrichten.
                </li>
                <li>
                    Ihr privates Handy ist nicht nötig: Ein Sicherheitsschlüssel
                    der Schule geht auch.
                </li>
                <li>
                    Gleicht Ihr Gerät Passkeys ab, liegt er samt Ihrer
                    E-Mail-Adresse auch bei Apple, Google oder Microsoft.
                </li>
            </ul>
            {error ? (
                <Alert variant="destructive" announce>
                    {error}
                </Alert>
            ) : null}
            <Field
                label="Bezeichnung"
                hint="Damit Sie das Gerät wiedererkennen, z. B. «Handy» oder «Laptop»."
                error={errors.label}
                required
            >
                <Input
                    maxLength={40}
                    autoComplete="off"
                    value={label}
                    onChange={(e) => setLabel(e.target.value)}
                />
            </Field>
            {needsPassword ? (
                <Field
                    label="Ihr Passwort"
                    error={errors.current_password}
                    required
                >
                    <Input
                        type="password"
                        autoComplete="current-password"
                        value={password}
                        onChange={(e) => setPassword(e.target.value)}
                    />
                </Field>
            ) : null}
            <Button type="submit" className="w-fit" loading={isBusy}>
                Passkey einrichten
            </Button>
        </form>
    );
}
