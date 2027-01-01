import { Alert, Button, Field, Input } from '@eduksx/ui';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { useSend } from '@/components/action-provider';
import { follow, useCanUsePasskeys } from '@/components/passkey-button';
import { createPasskey } from '@/lib/passkeys';

/** Passkey einrichten: Bezeichnung, bei Bedarf das bisherige oder ein neues Passwort, danach fragt das Gerät. */
export default function PasskeyForm({
    needsPassword = false,
    newPasswordMin,
    path = '/anmelden/einrichten/passkey',
}: {
    needsPassword?: boolean;
    /** Nach einem Zurücksetzen gehört ein neues Passwort dazu; Mindestlänge */
    newPasswordMin?: number;
    path?: string;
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
        if (newPasswordMin !== undefined && password.length < newPasswordMin) {
            setErrors({
                password: `Bitte mindestens ${newPasswordMin} Zeichen eingeben.`,
            });

            return;
        }
        setIsBusy(true);
        await create();
        setIsBusy(false);
    };
    const create = async (): Promise<void> => {
        const options = await send<PublicKeyCredentialCreationOptionsJSON>(
            'POST',
            `${path}/optionen`,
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
        const saved = await send<{ redirect: string }>('POST', path, {
            credential: created.credential,
            label,
            ...(newPasswordMin !== undefined ? { password } : {}),
        });
        if (saved.ok) {
            follow(saved.data);
        } else {
            setErrors(saved.errors);
            setError(
                saved.errors.label || saved.errors.password ? '' : saved.detail,
            );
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
            {newPasswordMin !== undefined ? (
                <Field
                    label="Neues Passwort"
                    hint={`Mindestens ${newPasswordMin} Zeichen. Sie brauchen es, falls der Passkey einmal fehlt.`}
                    error={errors.password}
                    required
                >
                    <Input
                        type="password"
                        autoComplete="new-password"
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
