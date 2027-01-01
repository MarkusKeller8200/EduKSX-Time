import {
    Alert,
    Button,
    buttonClasses,
    Field,
    Input,
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@eduksx/ui';
import { useState } from 'react';
import { ActionError, useAction } from '@/components/action-provider';
import {
    ConfirmButton,
    EmptyRow,
    FormDialog,
    Panel,
    Section,
} from '@/components/kit';
import { follow } from '@/components/passkey-button';
import PasskeyForm from '@/components/passkey-form';
import { dateNumeric } from '@/time/format';

export type Passkey = {
    id: string;
    label: string;
    synced: boolean;
    created_on: string;
    last_used_on: string | null;
};

type Props = {
    passkeys: Passkey[];
    hasTotp: boolean;
    needsTwoFactor: boolean;
    /** Passkey-Pflicht: bis dahin richtet die Person den ersten Passkey ein; null, wenn nichts zu tun ist */
    passkeyDueOn: string | null;
    /** Kurz nach einem Eingriff der Administration, siehe Recovery::mayEnrollWithPassword */
    isEnrollmentPaused: boolean;
    isPasskeyNotice: boolean;
    recoveryCodesLeft: number;
};

/** Passkeys und zweiter Faktor unter «Konto» (KONZEPT-ANMELDUNG §3a, PP3): nur für die Person selbst. */
export default function PasskeySection({
    passkeys,
    hasTotp,
    needsTwoFactor,
    passkeyDueOn,
    isEnrollmentPaused,
    isPasskeyNotice,
    recoveryCodesLeft,
}: Props) {
    const hasFactor = hasTotp || passkeys.length > 0;
    const mustAsk = !hasFactor && needsTwoFactor;

    return (
        <Section
            title="Passkeys und zweiter Faktor"
            description="Mit einem Passkey melden Sie sich ohne Passwort an: mit PIN, Finger oder Gesicht. Er schützt auch vor gefälschten Anmeldeseiten."
        >
            {isPasskeyNotice && passkeys.length > 0 ? <Notice /> : null}
            {passkeyDueOn ? (
                <Alert
                    variant="warning"
                    title={`Bitte bis ${dateNumeric(passkeyDueOn)} einen Passkey einrichten`}
                >
                    <p>
                        Danach geht die Anmeldung nur noch mit Passkey. Kein
                        privates Gerät? Die Administration hilft mit einem
                        Sicherheitsschlüssel.
                    </p>
                    <a
                        href="/anmelden/passkey-einrichten"
                        className={buttonClasses({ className: 'mt-2 w-fit' })}
                    >
                        Passkey einrichten
                    </a>
                </Alert>
            ) : mustAsk ? (
                <Alert variant="warning">
                    Ihre Aufgabe verlangt einen zweiten Faktor. Bitte verlangen
                    Sie bei der Administration einen Link zum Einrichten. Bis
                    dahin sehen Sie nur Ihre eigenen Zeiten.
                </Alert>
            ) : isEnrollmentPaused ? (
                <Alert variant="info">
                    Die Administration hat vor Kurzem Ihr Passwort zurückgesetzt
                    oder Ihre E-Mail geändert. Einen Passkey oder zweiten Faktor
                    können Sie 7 Tage danach einrichten. War das nicht Ihr
                    Wunsch? Bitte melden Sie sich bei der Schulleitung.
                </Alert>
            ) : (
                <>
                    <Panel>
                        <Table scrollLabel="Passkeys">
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Passkey</TableHead>
                                    <TableHead>Eingerichtet</TableHead>
                                    <TableHead>Zuletzt benutzt</TableHead>
                                    <TableHead>
                                        <span className="sr-only">Aktion</span>
                                    </TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {passkeys.length === 0 ? (
                                    <EmptyRow columns={4}>
                                        Noch kein Passkey.
                                    </EmptyRow>
                                ) : (
                                    passkeys.map((passkey) => (
                                        <PasskeyRow
                                            key={passkey.id}
                                            passkey={passkey}
                                        />
                                    ))
                                )}
                            </TableBody>
                        </Table>
                    </Panel>
                    {passkeys.length === 1 ? (
                        <p className="text-sm text-muted-foreground">
                            Tipp: Richten Sie auf einem anderen Gerät einen
                            zweiten Passkey ein. Dann kommen Sie auch hinein,
                            wenn eines fehlt.
                        </p>
                    ) : null}
                    <AddPasskey needsPassword={!hasFactor} />
                </>
            )}
            {hasTotp ? (
                <p>✓ Code aus der Authenticator-App eingerichtet</p>
            ) : null}
            {!hasFactor &&
            !needsTwoFactor &&
            !passkeyDueOn &&
            !isEnrollmentPaused ? (
                <a
                    href="/anmelden/einrichten"
                    className="w-fit underline underline-offset-4"
                >
                    Lieber einen Code aus einer Authenticator-App?
                </a>
            ) : null}
            {hasFactor && !passkeyDueOn ? (
                <RecoveryCodes left={recoveryCodesLeft} />
            ) : null}
        </Section>
    );
}

/** Kam ein Passkey dazu oder ist das Passwort neu, prüft die Person ihre Liste. */
function Notice() {
    const action = useAction();

    return (
        <Alert variant="warning">
            <p>
                Bitte prüfen: Gehören alle Passkeys in der Liste Ihnen? Einen
                unbekannten bitte entfernen und das Passwort ändern.
            </p>
            <Button
                size="sm"
                variant="outline"
                className="mt-2"
                loading={action.isBusy}
                onClick={() =>
                    void action.run('POST', '/konto/passkeys/geprueft', {
                        body: {},
                    })
                }
            >
                Ja, alle gehören mir
            </Button>
            <ActionError action={action} />
        </Alert>
    );
}

function PasskeyRow({ passkey }: { passkey: Passkey }) {
    const [label, setLabel] = useState(passkey.label);

    return (
        <TableRow>
            <TableCell>
                {passkey.label}
                <span className="block text-xs text-muted-foreground">
                    {passkey.synced
                        ? 'wird zwischen Geräten abgeglichen'
                        : 'nur auf diesem Gerät'}
                </span>
            </TableCell>
            <TableCell>{dateNumeric(passkey.created_on)}</TableCell>
            <TableCell>
                {passkey.last_used_on
                    ? dateNumeric(passkey.last_used_on)
                    : 'noch nie'}
            </TableCell>
            <TableCell className="text-right">
                <div className="flex flex-wrap justify-end gap-1">
                    <FormDialog
                        label="Umbenennen"
                        ariaLabel={`${passkey.label} umbenennen`}
                        title="Passkey umbenennen"
                        variant="ghost"
                        onOpen={() => setLabel(passkey.label)}
                        save={(action) =>
                            action.run('PUT', `/konto/passkeys/${passkey.id}`, {
                                body: { label },
                                done: 'Passkey umbenannt',
                            })
                        }
                    >
                        {({ errors }) => (
                            <Field
                                label="Bezeichnung"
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
                        )}
                    </FormDialog>
                    <ConfirmButton
                        label="Entfernen"
                        ariaLabel={`${passkey.label} entfernen`}
                        title={`${passkey.label} entfernen?`}
                        description="Mit diesem Passkey geht dann keine Anmeldung mehr. Alle anderen Sitzungen und verbundenen Geräte werden abgemeldet."
                        confirmLabel="Entfernen"
                        run={(action) =>
                            action.run(
                                'DELETE',
                                `/konto/passkeys/${passkey.id}`,
                                { done: 'Passkey entfernt' },
                            )
                        }
                    />
                </div>
            </TableCell>
        </TableRow>
    );
}

function AddPasskey({ needsPassword }: { needsPassword: boolean }) {
    const [isOpen, setIsOpen] = useState(false);

    return isOpen ? (
        <PasskeyForm needsPassword={needsPassword} />
    ) : (
        <button
            type="button"
            className={buttonClasses({
                variant: 'outline',
                className: 'w-fit',
            })}
            onClick={() => setIsOpen(true)}
        >
            Passkey hinzufügen
        </button>
    );
}

function RecoveryCodes({ left }: { left: number }) {
    return (
        <div className="flex flex-wrap items-center gap-3">
            <p>
                {left === 0
                    ? 'Keine Wiederherstellungscodes übrig.'
                    : `Noch ${left} ${left === 1 ? 'Wiederherstellungscode' : 'Wiederherstellungscodes'} für den Notfall.`}
            </p>
            <ConfirmButton
                label="Neue Codes"
                title="Neue Wiederherstellungscodes erstellen?"
                description="Die bisherigen Codes gelten danach nicht mehr."
                confirmLabel="Erstellen"
                tone="default"
                run={async (action) => {
                    const result = await action.run<{ redirect: string }>(
                        'POST',
                        '/konto/wiederherstellungscodes',
                        { body: {}, isLeaving: true },
                    );
                    if (result) {
                        follow(result.data);
                    }

                    return result;
                }}
            />
        </div>
    );
}
