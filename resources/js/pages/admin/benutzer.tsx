import {
    Alert,
    Badge,
    CopyField,
    Dialog,
    Field,
    Input,
    NativeSelect,
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@eduksx/ui';
import { useState } from 'react';
import type { Action } from '@/components/action-provider';
import { ConfirmButton, FormDialog, Panel, Section } from '@/components/kit';
import AppLayout from '@/layouts/app-layout';
import { etagOf } from '@/lib/api';
import { dateNumeric } from '@/time/format';

type User = {
    id: string;
    name: string;
    email: string;
    /** Gesetzt, bis die neue E-Mail bestätigt ist */
    previous_email: string | null;
    role: 'reader' | 'editor' | 'admin';
    has_two_factor: boolean;
    has_passkey: boolean;
    /** Zurückgesetzt, der neue Faktor fehlt noch */
    needs_factor_link: boolean;
    is_active: boolean;
    lock_reason: 'no_passkey' | null;
    last_login_on: string | null;
    lock_version: number;
};

type PendingReset = {
    id: string;
    name: string;
    requested_by: string;
    is_own: boolean;
    expires_at: string;
};

type AdminRequest = PendingReset & {
    email: string;
    is_created_by_requester: boolean;
    has_two_factor: boolean;
    last_login_on: string | null;
};

/** Was nach einem Schritt am zweiten Faktor zu tun bleibt. */
type Outcome = {
    name: string;
    kind: 'pending' | 'code' | 'mailed';
    code?: string;
};

const ROLE: Record<User['role'], string> = {
    reader: 'Mitarbeitende',
    editor: 'Schulverwaltung',
    admin: 'Administration',
};

/** Konten (KONZEPT-ANMELDUNG §3): Es gibt keine Registrierung; das Passwort setzt die Person über einen Link. */
export default function Users({
    users,
    linkHours,
    isResetByMail,
    isPasskeyDuty,
    passkeyExceptions,
    ownEmailChanges,
    pendingResets,
    adminRequests,
}: {
    users: User[];
    linkHours: number;
    isResetByMail: boolean;
    isPasskeyDuty: boolean;
    passkeyExceptions: { user_id: string; until: string }[];
    ownEmailChanges: string[];
    pendingResets: PendingReset[];
    adminRequests: AdminRequest[];
}) {
    const [link, setLink] = useState<{
        name: string;
        url: string;
        isFactor?: boolean;
    } | null>(null);
    const exceptions = new Map(
        passkeyExceptions.map(({ user_id, until }) => [user_id, until]),
    );
    const [outcome, setOutcome] = useState<Outcome | null>(null);

    const factorLink = async (
        action: Action,
        method: 'POST' | 'DELETE',
        user: User,
        check?: string,
    ) => {
        const result = await action.run<{
            two_factor_link: string | null;
            reset_status?: 'pending' | 'issued';
            reset_code?: string | null;
        }>(
            method,
            `org/users/${user.id}/${method === 'POST' ? 'two-factor-link' : 'two-factor'}`,
            { etag: etagOf(user), body: check ? { check } : undefined },
        );
        if (result?.data) {
            const {
                two_factor_link: url,
                reset_status,
                reset_code,
            } = result.data;
            if (url) {
                setLink({ name: user.name, url, isFactor: true });
            } else if (reset_status === 'pending') {
                setOutcome({ name: user.name, kind: 'pending' });
            } else if (reset_code) {
                setOutcome({ name: user.name, kind: 'code', code: reset_code });
            } else {
                setOutcome({ name: user.name, kind: 'mailed' });
            }
        }

        return result;
    };

    return (
        <AppLayout
            title="Konten"
            lead="Vorgesetzte brauchen keine eigene Rolle: Die Zuteilung unter «Personen» genügt."
            actions={
                <UserForm onCreated={(name, url) => setLink({ name, url })} />
            }
        >
            {adminRequests.length > 0 ? (
                <AdminRequests requests={adminRequests} />
            ) : null}
            {pendingResets.length > 0 ? (
                <PendingResets
                    resets={pendingResets}
                    onConfirmed={(name, code) =>
                        setOutcome({ name, kind: 'code', code })
                    }
                />
            ) : null}
            <Panel>
                <Table scrollLabel="Konten">
                    <TableHeader>
                        <TableRow>
                            <TableHead>Name</TableHead>
                            <TableHead>Rolle</TableHead>
                            <TableHead>Zweiter Faktor</TableHead>
                            <TableHead>Letzte Anmeldung</TableHead>
                            <TableHead>
                                <span className="sr-only">Aktion</span>
                            </TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {users.map((user) => (
                            <TableRow key={user.id}>
                                <TableCell>
                                    <span className="font-medium">
                                        {user.name}
                                    </span>
                                    {!user.is_active ? (
                                        <Badge
                                            variant="secondary"
                                            className="ml-2"
                                        >
                                            {user.lock_reason
                                                ? 'gesperrt, kein Passkey'
                                                : 'gesperrt'}
                                        </Badge>
                                    ) : null}
                                    <span className="block text-xs text-muted-foreground">
                                        {user.email}
                                    </span>
                                    {user.previous_email ? (
                                        <span className="block text-xs text-muted-foreground">
                                            Noch nicht bestätigt, Links gehen an{' '}
                                            {user.previous_email}
                                            {ownEmailChanges.includes(user.id)
                                                ? '. Bestätigen muss eine andere Person.'
                                                : null}
                                        </span>
                                    ) : null}
                                </TableCell>
                                <TableCell>{ROLE[user.role]}</TableCell>
                                <TableCell>
                                    {factorText(user, isPasskeyDuty)}
                                    {exceptions.has(user.id) ? (
                                        <span className="block text-xs text-muted-foreground">
                                            Ausnahme bis{' '}
                                            {dateNumeric(
                                                exceptions.get(user.id) ?? '',
                                            )}
                                        </span>
                                    ) : null}
                                </TableCell>
                                <TableCell>
                                    {user.last_login_on
                                        ? dateNumeric(user.last_login_on)
                                        : 'noch nie'}
                                </TableCell>
                                <TableCell className="text-right">
                                    <div className="flex flex-wrap justify-end gap-1">
                                        <UserForm user={user} />
                                        {user.previous_email &&
                                        !ownEmailChanges.includes(user.id) ? (
                                            <CheckedDialog
                                                label="E-Mail bestätigen"
                                                ariaLabel={`Neue E-Mail von ${user.name} bestätigen`}
                                                title={`Gehört ${user.email} wirklich ${user.name}?`}
                                                description="Bitte bei der Person selbst prüfen. Danach gehen Links für ihren Zugang an die neue E-Mail."
                                                submitLabel="Bestätigen"
                                                save={(action, check) =>
                                                    action.run(
                                                        'POST',
                                                        `org/users/${user.id}/email-confirmation`,
                                                        {
                                                            body: { check },
                                                            etag: etagOf(user),
                                                            done: 'E-Mail bestätigt',
                                                        },
                                                    )
                                                }
                                            />
                                        ) : null}
                                        <CheckedDialog
                                            label="Link"
                                            ariaLabel={`Link zum Passwort für ${user.name}`}
                                            title={`Neuen Link für ${user.name} erstellen?`}
                                            description={`Damit setzt die Person ihr Passwort neu. Der Link gilt ${linkHours} Stunden und nur einmal.`}
                                            submitLabel="Link erstellen"
                                            save={async (action, check) => {
                                                const result =
                                                    await action.run<{
                                                        setup_link: string;
                                                    }>(
                                                        'POST',
                                                        `org/users/${user.id}/setup-link`,
                                                        {
                                                            body: { check },
                                                            etag: etagOf(user),
                                                        },
                                                    );
                                                if (result?.data) {
                                                    setLink({
                                                        name: user.name,
                                                        url: result.data
                                                            .setup_link,
                                                    });
                                                }

                                                return result;
                                            }}
                                        />
                                        {/* Administration: nur auf dem Server */}
                                        {(user.has_two_factor ||
                                            (isResetByMail &&
                                                user.needs_factor_link) ||
                                            isPasskeyDuty) &&
                                        user.role !== 'admin' ? (
                                            isResetByMail ? (
                                                <CheckedDialog
                                                    label="2FA zurücksetzen"
                                                    ariaLabel={`2FA zurücksetzen: ${user.name}`}
                                                    title={`Zweiten Faktor von ${user.name} zurücksetzen?`}
                                                    description="Entfernt Codes und Passkeys und meldet überall ab. Die Person erhält einen Link per Mail, Sie einen Code für sie. Bei erhöhten Rechten bestätigt zuerst eine zweite Person der Administration, sie erhält dann auch den Code."
                                                    submitLabel="Zurücksetzen"
                                                    save={(action, check) =>
                                                        factorLink(
                                                            action,
                                                            'DELETE',
                                                            user,
                                                            check,
                                                        )
                                                    }
                                                />
                                            ) : (
                                                <ConfirmButton
                                                    label="2FA zurücksetzen"
                                                    variant="ghost"
                                                    ariaLabel={`2FA zurücksetzen: ${user.name}`}
                                                    title={`Zweiten Faktor von ${user.name} zurücksetzen?`}
                                                    description={
                                                        'Bitte zuerst persönlich prüfen, wer fragt. Entfernt Codes und Passkeys und meldet überall ab. Danach erhalten Sie einen Link zum Einrichten. Das Passwort kann in den nächsten 7 Tagen nur eine andere Person zurücksetzen.'
                                                    }
                                                    confirmLabel="Zurücksetzen"
                                                    run={(action) =>
                                                        factorLink(
                                                            action,
                                                            'DELETE',
                                                            user,
                                                        )
                                                    }
                                                />
                                            )
                                        ) : null}
                                        {!user.has_two_factor &&
                                        user.role !== 'admin' &&
                                        (!isPasskeyDuty ||
                                            exceptions.has(user.id)) &&
                                        !(
                                            isResetByMail &&
                                            user.needs_factor_link
                                        ) ? (
                                            <CheckedDialog
                                                label="2FA-Link"
                                                ariaLabel={`Link für den zweiten Faktor von ${user.name}`}
                                                title={`Link für den zweiten Faktor von ${user.name} erstellen?`}
                                                description="Damit und mit dem eigenen Passwort richtet die Person einen Passkey oder Code ein. Das Passwort kann in den nächsten 7 Tagen nur eine andere Person zurücksetzen."
                                                submitLabel="Link erstellen"
                                                save={(action, check) =>
                                                    factorLink(
                                                        action,
                                                        'POST',
                                                        user,
                                                        check,
                                                    )
                                                }
                                            />
                                        ) : null}
                                        {isPasskeyDuty &&
                                        user.role === 'reader' &&
                                        user.is_active ? (
                                            <PasskeyException
                                                user={user}
                                                until={exceptions.get(user.id)}
                                            />
                                        ) : null}
                                        {user.is_active ? (
                                            <ConfirmButton
                                                label="Sperren"
                                                variant="ghost"
                                                ariaLabel={`${user.name} sperren`}
                                                title={`${user.name} sperren?`}
                                                description="Die Person wird sofort überall abgemeldet. Ihre Zeiten bleiben bis zum Ende der Aufbewahrung."
                                                confirmLabel="Sperren"
                                                run={(action) =>
                                                    setActive(action, user)
                                                }
                                            />
                                        ) : (
                                            <CheckedDialog
                                                label="Entsperren"
                                                ariaLabel={`${user.name} entsperren`}
                                                title={`${user.name} entsperren?`}
                                                description={
                                                    user.lock_reason
                                                        ? 'Das Konto wurde ohne Passkey automatisch gesperrt. Danach bitte «2FA zurücksetzen», sonst kann die Person sich nicht anmelden.'
                                                        : undefined
                                                }
                                                submitLabel="Entsperren"
                                                save={(action, check) =>
                                                    setActive(
                                                        action,
                                                        user,
                                                        check,
                                                    )
                                                }
                                            />
                                        )}
                                    </div>
                                </TableCell>
                            </TableRow>
                        ))}
                    </TableBody>
                </Table>
            </Panel>
            <Dialog
                open={link !== null}
                onOpenChange={() => setLink(null)}
                title={`Link für ${link?.name ?? ''}`}
                description={`Gilt ${linkHours} Stunden.`}
            >
                <div className="flex flex-col gap-3">
                    <CopyField
                        label={
                            link?.isFactor
                                ? 'Link für den zweiten Faktor'
                                : 'Link zum Passwort'
                        }
                        value={link?.url ?? ''}
                    />
                    <Alert variant="warning">
                        {link?.isFactor
                            ? 'Der Link wirkt nur zusammen mit dem Passwort der Person. Bitte nur direkt an sie geben.'
                            : 'Wer den Link hat, setzt das Passwort. Bitte nur direkt an die Person geben.'}
                    </Alert>
                </div>
            </Dialog>
            <Dialog
                open={outcome !== null}
                onOpenChange={() => setOutcome(null)}
                title={
                    outcome?.kind === 'pending'
                        ? 'Zweite Person nötig'
                        : outcome?.kind === 'code'
                          ? `Code für ${outcome.name}`
                          : 'Link verschickt'
                }
                description={
                    outcome?.kind === 'pending'
                        ? `${outcome.name} hat erhöhte Rechte. Eine andere Person der Administration bestätigt den Antrag innert 7 Tagen auf dieser Seite. Bis dahin ändert sich nichts.`
                        : outcome?.kind === 'code'
                          ? 'Die Person hat einen Link per Mail erhalten. Er gilt 60 Minuten und nur mit diesem Code.'
                          : `${outcome?.name ?? ''} erhält einen Link per Mail. Er gilt ${linkHours} Stunden und nur zusammen mit dem eigenen Passwort.`
                }
            >
                {outcome?.kind === 'code' ? (
                    <div className="flex flex-col gap-3">
                        <CopyField label="Code" value={outcome.code ?? ''} />
                        <Alert variant="warning">
                            Der Code erscheint nur jetzt. Bitte persönlich oder
                            mit einem Anruf auf eine schon bekannte Nummer
                            weitergeben, nie per Mail.
                        </Alert>
                    </div>
                ) : null}
            </Dialog>
        </AppLayout>
    );
}

const setActive = (action: Action, user: User, check?: string) =>
    action.run('PUT', `org/users/${user.id}/active`, {
        body: { is_active: !user.is_active, check },
        etag: etagOf(user),
        done: user.is_active ? 'Konto gesperrt' : 'Konto entsperrt',
    });

function factorText(user: User, isPasskeyDuty: boolean): string {
    if (user.has_passkey) {
        return 'Passkey';
    }
    if (user.has_two_factor) {
        return isPasskeyDuty ? 'Code, Passkey fehlt' : 'Code';
    }

    return user.needs_factor_link
        ? 'zurückgesetzt'
        : isPasskeyDuty
          ? 'Passkey fehlt'
          : '–';
}

/** Befristete Ausnahme von der Passkey-Pflicht; einen Grund fragt das Formular absichtlich nicht. */
function PasskeyException({ user, until }: { user: User; until?: string }) {
    const [days, setDays] = useState('30');

    return (
        <>
            <FormDialog
                label={until ? 'Ausnahme verlängern' : 'Ausnahme'}
                ariaLabel={`Ausnahme von der Passkey-Pflicht für ${user.name}`}
                title={`Ausnahme für ${user.name}`}
                description="Die Person meldet sich so lange mit Passwort und Code der Authenticator-App an. Sie und die Funktionsadresse erhalten eine Mail. Der Grund wird nicht gespeichert."
                variant="ghost"
                submitLabel="Erteilen"
                onOpen={() => setDays('30')}
                save={(action) =>
                    action.run(
                        'PUT',
                        `org/users/${user.id}/passkey-exception`,
                        {
                            body: { days: Number(days) },
                            done: 'Ausnahme erteilt',
                        },
                    )
                }
            >
                {({ errors }) => (
                    <Field
                        label="Dauer in Tagen"
                        hint="1 bis 90, ab heute gezählt."
                        error={errors.days}
                        required
                    >
                        <Input
                            type="number"
                            inputMode="numeric"
                            min={1}
                            max={90}
                            value={days}
                            onChange={(e) => setDays(e.target.value)}
                        />
                    </Field>
                )}
            </FormDialog>
            {until ? (
                <ConfirmButton
                    label="Ausnahme beenden"
                    variant="ghost"
                    ariaLabel={`Ausnahme für ${user.name} beenden`}
                    title={`Ausnahme für ${user.name} beenden?`}
                    description="Die Person wird abgemeldet und richtet bei der nächsten Anmeldung einen Passkey ein."
                    confirmLabel="Beenden"
                    run={(action) =>
                        action.run(
                            'DELETE',
                            `org/users/${user.id}/passkey-exception`,
                            { done: 'Ausnahme beendet' },
                        )
                    }
                />
            ) : null}
        </>
    );
}

/** Anträge auf die Rolle «Administration»; bestätigen muss eine andere Person. */
function AdminRequests({ requests }: { requests: AdminRequest[] }) {
    return (
        <Section
            title="Administration beantragt"
            description="Wer die Rolle erhält, verwaltet alle Konten. Darum bestätigt eine zweite Person, die die Rolle seit mindestens 7 Tagen hat. Gibt es keine, erteilt der Betrieb die Rolle auf dem Server."
        >
            <Panel>
                <ul className="divide-y divide-border">
                    {requests.map((request) => (
                        <li
                            key={request.id}
                            className="flex flex-wrap items-center justify-between gap-2 px-4 py-2.5"
                        >
                            <span className="min-w-0">
                                <span className="font-medium">
                                    {request.name}
                                </span>
                                <span className="block text-xs break-words text-muted-foreground">
                                    {request.email} · beantragt von{' '}
                                    {request.is_own
                                        ? 'Ihnen'
                                        : request.requested_by}
                                    , gültig bis{' '}
                                    {dateNumeric(request.expires_at)}
                                </span>
                                {!request.has_two_factor ? (
                                    <span className="block text-xs text-muted-foreground">
                                        Bestätigen geht, sobald die Person ihren
                                        zweiten Faktor eingerichtet hat.
                                    </span>
                                ) : null}
                            </span>
                            <span className="flex flex-wrap gap-1">
                                {!request.is_own && request.has_two_factor ? (
                                    <ConfirmButton
                                        label="Bestätigen"
                                        ariaLabel={`Administration für ${request.name} bestätigen`}
                                        title={`${request.name} zur Administration machen?`}
                                        description={`Bitte persönlich prüfen: Gehört ${request.email} dieser Person, und ist es nicht ein weiteres Konto von ${request.requested_by}? ${request.is_created_by_requester ? `${request.requested_by} hat das Konto selbst angelegt. ` : ''}Letzte Anmeldung: ${request.last_login_on ? dateNumeric(request.last_login_on) : 'noch nie'}.`}
                                        confirmLabel="Rolle erteilen"
                                        run={(action) =>
                                            action.run(
                                                'POST',
                                                `org/admin-requests/${request.id}/confirm`,
                                                { done: 'Rolle erteilt' },
                                            )
                                        }
                                    />
                                ) : null}
                                <ConfirmButton
                                    label={
                                        request.is_own
                                            ? 'Zurückziehen'
                                            : 'Ablehnen'
                                    }
                                    variant="ghost"
                                    ariaLabel={`Antrag auf Administration für ${request.name} ${request.is_own ? 'zurückziehen' : 'ablehnen'}`}
                                    title={
                                        request.is_own
                                            ? 'Antrag zurückziehen?'
                                            : 'Antrag ablehnen?'
                                    }
                                    description="Das Konto behält seine bisherige Rolle."
                                    confirmLabel={
                                        request.is_own
                                            ? 'Zurückziehen'
                                            : 'Ablehnen'
                                    }
                                    run={(action) =>
                                        action.run(
                                            'DELETE',
                                            `org/admin-requests/${request.id}`,
                                        )
                                    }
                                />
                            </span>
                        </li>
                    ))}
                </ul>
            </Panel>
        </Section>
    );
}

/** Ohne erhöhte Rechte genügt der Link an die bisherige Adresse (ZF11); sonst weist der Server ab. */
const UNCHECKED = 'unchecked';

/** Auswahl, wie die Anfrage geprüft ist. */
function CheckField({
    value,
    onChange,
    error,
}: {
    value: string;
    onChange: (value: string) => void;
    error?: string;
}) {
    return (
        <Field
            label="Wie haben Sie die Anfrage geprüft?"
            required
            hint="Bei erhöhten Rechten nötig. Eine Mail oder ein Anruf der Person genügt dort nicht: Stimme und Bild lassen sich fälschen."
            error={error}
        >
            <NativeSelect
                value={value}
                onChange={(e) => onChange(e.target.value)}
            >
                <option value="">Bitte wählen</option>
                <option value="in_person">Persönlich vor Ort</option>
                <option value="call_back">
                    Rückruf auf eine schon bekannte Nummer
                </option>
                <option value={UNCHECKED}>
                    Nicht geprüft, Konto ohne erhöhte Rechte
                </option>
            </NativeSelect>
        </Field>
    );
}

const CHECK_MISSING = 'Bitte angeben, wie Sie die Anfrage geprüft haben.';

/** Eingriff in einen fremden Zugang; die Administration gibt an, wie sie die Anfrage geprüft hat (KONZEPT-ANMELDUNG ZF11). */
function CheckedDialog({
    save,
    ...dialog
}: {
    label: string;
    ariaLabel: string;
    title: string;
    description?: string;
    submitLabel: string;
    save: (action: Action, check?: string) => Promise<unknown>;
}) {
    const [check, setCheck] = useState('');
    const [isMissing, setIsMissing] = useState(false);

    return (
        <FormDialog
            {...dialog}
            variant="ghost"
            onOpen={() => {
                setCheck('');
                setIsMissing(false);
            }}
            save={async (action) => {
                setIsMissing(check === '');

                return check === ''
                    ? null
                    : save(action, check === UNCHECKED ? undefined : check);
            }}
        >
            {({ errors }) => (
                <CheckField
                    value={check}
                    onChange={(value) => {
                        setCheck(value);
                        setIsMissing(false);
                    }}
                    error={isMissing ? CHECK_MISSING : errors.check}
                />
            )}
        </FormDialog>
    );
}

/** Anträge zum Zurücksetzen bei Konten mit erhöhten Rechten; bestätigen muss eine andere Person. */
function PendingResets({
    resets,
    onConfirmed,
}: {
    resets: PendingReset[];
    onConfirmed: (name: string, code: string) => void;
}) {
    return (
        <Section
            title="Wartet auf eine zweite Person"
            description="Zurücksetzen des zweiten Faktors bei Konten mit erhöhten Rechten."
        >
            <Panel>
                <ul className="divide-y divide-border">
                    {resets.map((reset) => (
                        <li
                            key={reset.id}
                            className="flex flex-wrap items-center justify-between gap-2 px-4 py-2.5"
                        >
                            <span className="min-w-0">
                                <span className="font-medium">
                                    {reset.name}
                                </span>
                                <span className="block text-xs text-muted-foreground">
                                    beantragt von{' '}
                                    {reset.is_own
                                        ? 'Ihnen'
                                        : reset.requested_by}
                                    , gültig bis {dateNumeric(reset.expires_at)}
                                </span>
                            </span>
                            <span className="flex flex-wrap gap-1">
                                {!reset.is_own ? (
                                    <ConfirmButton
                                        label="Bestätigen"
                                        ariaLabel={`Zurücksetzen für ${reset.name} bestätigen`}
                                        title={`Zweiten Faktor von ${reset.name} zurücksetzen?`}
                                        description="Bitte selbst prüfen, wer fragt. Danach erhält die Person einen Link per Mail und Sie einen Code für sie."
                                        confirmLabel="Zurücksetzen"
                                        run={async (action) => {
                                            const result = await action.run<{
                                                reset_code: string;
                                            }>(
                                                'POST',
                                                `org/factor-resets/${reset.id}/confirm`,
                                            );
                                            if (result?.data) {
                                                onConfirmed(
                                                    reset.name,
                                                    result.data.reset_code,
                                                );
                                            }

                                            return result;
                                        }}
                                    />
                                ) : null}
                                <ConfirmButton
                                    label={
                                        reset.is_own
                                            ? 'Zurückziehen'
                                            : 'Ablehnen'
                                    }
                                    variant="ghost"
                                    ariaLabel={`Antrag für ${reset.name} ${reset.is_own ? 'zurückziehen' : 'ablehnen'}`}
                                    title={
                                        reset.is_own
                                            ? 'Antrag zurückziehen?'
                                            : 'Antrag ablehnen?'
                                    }
                                    description="Der zweite Faktor bleibt, wie er ist."
                                    confirmLabel={
                                        reset.is_own
                                            ? 'Zurückziehen'
                                            : 'Ablehnen'
                                    }
                                    run={(action) =>
                                        action.run(
                                            'DELETE',
                                            `org/factor-resets/${reset.id}`,
                                        )
                                    }
                                />
                            </span>
                        </li>
                    ))}
                </ul>
            </Panel>
        </Section>
    );
}

function UserForm({
    user,
    onCreated,
}: {
    user?: User;
    onCreated?: (name: string, url: string) => void;
}) {
    const initial = {
        name: user?.name ?? '',
        email: user?.email ?? '',
        role: user?.role ?? 'reader',
    };
    const [data, setData] = useState(initial);
    const [check, setCheck] = useState('');
    const isEmailChanged = user !== undefined && data.email !== user.email;

    return (
        <FormDialog
            label={user ? 'Ändern' : 'Neues Konto'}
            ariaLabel={user ? `${user.name} ändern` : undefined}
            title={user ? 'Konto ändern' : 'Neues Konto'}
            description={
                user
                    ? undefined
                    : 'Danach erhalten Sie einen Link, mit dem die Person ihr Passwort setzt.'
            }
            variant={user ? 'ghost' : 'default'}
            size={user ? 'sm' : 'default'}
            onOpen={() => {
                setData(initial);
                setCheck('');
            }}
            save={async (action) => {
                if (user) {
                    return action.run('PUT', `org/users/${user.id}`, {
                        body: {
                            ...data,
                            check:
                                isEmailChanged && check !== UNCHECKED
                                    ? check || undefined
                                    : undefined,
                        },
                        etag: etagOf(user),
                        done:
                            data.role === 'admin' && user.role !== 'admin'
                                ? 'Beantragt: Eine zweite Person bestätigt die Rolle'
                                : 'Konto geändert',
                    });
                }
                const result = await action.run<{ setup_link: string }>(
                    'POST',
                    'org/users',
                    { body: data },
                );
                if (result?.data) {
                    onCreated?.(data.name, result.data.setup_link);
                }

                return result;
            }}
        >
            {({ errors }) => (
                <>
                    <Field label="Name" required error={errors.name}>
                        <Input
                            maxLength={120}
                            autoComplete="off"
                            value={data.name}
                            onChange={(e) =>
                                setData({ ...data, name: e.target.value })
                            }
                        />
                    </Field>
                    <Field label="E-Mail" required error={errors.email}>
                        <Input
                            type="email"
                            autoComplete="off"
                            value={data.email}
                            onChange={(e) =>
                                setData({ ...data, email: e.target.value })
                            }
                        />
                    </Field>
                    {isEmailChanged ? (
                        <>
                            <CheckField
                                value={check}
                                onChange={setCheck}
                                error={errors.check}
                            />
                            <Alert variant="info">
                                War die Person schon angemeldet, gehen Links für
                                ihren Zugang weiter an die bisherige E-Mail. Die
                                neue bestätigt sie unter «Konto» oder eine
                                andere Person der Administration.
                            </Alert>
                        </>
                    ) : null}
                    <Field
                        label="Rolle"
                        error={errors.role}
                        hint={
                            data.role === 'admin' && user?.role !== 'admin'
                                ? 'Die Administration bestätigt eine zweite Person. Bis dahin bleibt die bisherige Rolle, ein neues Konto beginnt als Mitarbeitende.'
                                : 'Schulverwaltung und Administration brauchen einen zweiten Faktor.'
                        }
                    >
                        <NativeSelect
                            value={data.role}
                            onChange={(e) =>
                                setData({
                                    ...data,
                                    role: e.target.value as User['role'],
                                })
                            }
                        >
                            {Object.entries(ROLE).map(([key, label]) => (
                                <option key={key} value={key}>
                                    {label}
                                </option>
                            ))}
                        </NativeSelect>
                    </Field>
                </>
            )}
        </FormDialog>
    );
}
