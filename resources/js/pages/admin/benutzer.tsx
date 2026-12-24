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
import { ConfirmButton, FormDialog, Panel } from '@/components/kit';
import AppLayout from '@/layouts/app-layout';
import { etagOf } from '@/lib/api';
import { dateNumeric } from '@/time/format';

type User = {
    id: string;
    name: string;
    email: string;
    role: 'reader' | 'editor' | 'admin';
    has_two_factor: boolean;
    is_active: boolean;
    last_login_on: string | null;
    lock_version: number;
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
}: {
    users: User[];
    linkHours: number;
}) {
    const [link, setLink] = useState<{
        name: string;
        url: string;
        isFactor?: boolean;
    } | null>(null);

    const factorLink = async (
        action: Action,
        method: 'POST' | 'DELETE',
        user: User,
    ) => {
        const result = await action.run<{ two_factor_link: string }>(
            method,
            `org/users/${user.id}/${method === 'POST' ? 'two-factor-link' : 'two-factor'}`,
            { etag: etagOf(user) },
        );
        if (result?.data) {
            setLink({
                name: user.name,
                url: result.data.two_factor_link,
                isFactor: true,
            });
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
                                            gesperrt
                                        </Badge>
                                    ) : null}
                                    <span className="block text-xs text-muted-foreground">
                                        {user.email}
                                    </span>
                                </TableCell>
                                <TableCell>{ROLE[user.role]}</TableCell>
                                <TableCell>
                                    {user.has_two_factor ? 'eingerichtet' : '–'}
                                </TableCell>
                                <TableCell>
                                    {user.last_login_on
                                        ? dateNumeric(user.last_login_on)
                                        : 'noch nie'}
                                </TableCell>
                                <TableCell className="text-right">
                                    <div className="flex flex-wrap justify-end gap-1">
                                        <UserForm user={user} />
                                        <ConfirmButton
                                            label="Link"
                                            variant="ghost"
                                            ariaLabel={`Link zum Passwort für ${user.name}`}
                                            title={`Neuen Link für ${user.name} erstellen?`}
                                            description={`Damit setzt die Person ihr Passwort neu. Der Link gilt ${linkHours} Stunden und nur einmal.`}
                                            confirmLabel="Link erstellen"
                                            tone="default"
                                            run={async (action) => {
                                                const result =
                                                    await action.run<{
                                                        setup_link: string;
                                                    }>(
                                                        'POST',
                                                        `org/users/${user.id}/setup-link`,
                                                        { etag: etagOf(user) },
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
                                        {user.has_two_factor &&
                                        user.role !== 'admin' ? (
                                            <ConfirmButton
                                                label="2FA zurücksetzen"
                                                variant="ghost"
                                                ariaLabel={`2FA zurücksetzen: ${user.name}`}
                                                title={`Zweiten Faktor von ${user.name} zurücksetzen?`}
                                                description="Bitte zuerst persönlich prüfen, wer fragt. Entfernt Codes und Passkeys und meldet überall ab. Danach erhalten Sie einen Link zum Einrichten. Das Passwort kann in den nächsten 24 Stunden nur eine andere Person zurücksetzen."
                                                confirmLabel="Zurücksetzen"
                                                run={(action) =>
                                                    factorLink(
                                                        action,
                                                        'DELETE',
                                                        user,
                                                    )
                                                }
                                            />
                                        ) : null}
                                        {!user.has_two_factor ? (
                                            <ConfirmButton
                                                label="2FA-Link"
                                                variant="ghost"
                                                ariaLabel={`Link für den zweiten Faktor von ${user.name}`}
                                                title={`Link für den zweiten Faktor von ${user.name} erstellen?`}
                                                description="Damit und mit dem eigenen Passwort richtet die Person einen Passkey oder Code ein. Das Passwort kann in den nächsten 24 Stunden nur eine andere Person zurücksetzen."
                                                confirmLabel="Link erstellen"
                                                tone="default"
                                                run={(action) =>
                                                    factorLink(
                                                        action,
                                                        'POST',
                                                        user,
                                                    )
                                                }
                                            />
                                        ) : null}
                                        <ConfirmButton
                                            label={
                                                user.is_active
                                                    ? 'Sperren'
                                                    : 'Entsperren'
                                            }
                                            variant="ghost"
                                            ariaLabel={`${user.name} ${user.is_active ? 'sperren' : 'entsperren'}`}
                                            title={`${user.name} ${user.is_active ? 'sperren' : 'entsperren'}?`}
                                            description={
                                                user.is_active
                                                    ? 'Die Person wird sofort überall abgemeldet. Ihre Zeiten bleiben bis zum Ende der Aufbewahrung.'
                                                    : undefined
                                            }
                                            confirmLabel={
                                                user.is_active
                                                    ? 'Sperren'
                                                    : 'Entsperren'
                                            }
                                            tone={
                                                user.is_active
                                                    ? 'destructive'
                                                    : 'default'
                                            }
                                            run={(action) =>
                                                action.run(
                                                    'PUT',
                                                    `org/users/${user.id}/active`,
                                                    {
                                                        body: {
                                                            is_active:
                                                                !user.is_active,
                                                        },
                                                        etag: etagOf(user),
                                                        done: user.is_active
                                                            ? 'Konto gesperrt'
                                                            : 'Konto entsperrt',
                                                    },
                                                )
                                            }
                                        />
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
        </AppLayout>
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
            onOpen={() => setData(initial)}
            save={async (action) => {
                if (user) {
                    return action.run('PUT', `org/users/${user.id}`, {
                        body: data,
                        etag: etagOf(user),
                        done: 'Konto geändert',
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
                    <Field
                        label="Rolle"
                        error={errors.role}
                        hint="Schulverwaltung und Administration brauchen einen zweiten Faktor."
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
