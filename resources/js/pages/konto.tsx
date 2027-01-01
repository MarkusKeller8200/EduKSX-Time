import { useForm } from '@inertiajs/react';
import {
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
import type { FormEvent } from 'react';
import { ConfirmButton, EmptyRow, Panel, Section } from '@/components/kit';
import PasskeySection from '@/components/passkey-section';
import type { Passkey } from '@/components/passkey-section';
import AppLayout from '@/layouts/app-layout';
import { dateNumeric, dateOf, WEEKDAYS } from '@/time/format';
import type { Schedule } from '@/time/types';

type Props = {
    account: { name: string; email: string; previous_email: string | null };
    mayConfirmEmail: boolean;
    needsTwoFactor: boolean;
    passkeyDueOn: string | null;
    isEnrollmentPaused: boolean;
    hasTotp: boolean;
    passkeys: Passkey[];
    isPasskeyNotice: boolean;
    recoveryCodesLeft: number;
    schedule: Schedule | null;
    devices: {
        id: string;
        label: string;
        last_used_on: string | null;
        expires_at: string;
        created_at: string;
    }[];
};

/** Eigenes Konto: Arbeitsmodell, verbundene Geräte (TI4), Passwort, zweiter Faktor, Auskunft (IDG). */
export default function Account({
    account,
    mayConfirmEmail,
    schedule,
    devices,
    ...security
}: Props) {
    return (
        <AppLayout
            title="Konto und Geräte"
            lead={`${account.name}, ${account.email}`}
        >
            {account.previous_email ? (
                <Section
                    title="Neue E-Mail bestätigen"
                    description={`Die Administration hat Ihre E-Mail auf ${account.email} geändert. Bis zur Bestätigung gehen Links für Ihren Zugang weiter an ${account.previous_email}.`}
                >
                    {mayConfirmEmail ? (
                        <div>
                            <ConfirmButton
                                label="E-Mail bestätigen"
                                title={`Ist ${account.email} Ihre Adresse?`}
                                description="Danach gehen Links und Meldungen nur noch dorthin."
                                confirmLabel="Bestätigen"
                                tone="default"
                                run={(action) =>
                                    action.run(
                                        'POST',
                                        'me/email-confirmation',
                                        {
                                            body: { email: account.email },
                                            done: 'E-Mail bestätigt',
                                        },
                                    )
                                }
                            />
                        </div>
                    ) : (
                        <p>
                            Stimmt die neue E-Mail? Dann bestätigt sie jemand
                            aus der Administration. Stimmt sie nicht, melden Sie
                            sich bitte sofort bei der Schule.
                        </p>
                    )}
                </Section>
            ) : null}
            <Section
                title="Verbundene Geräte"
                description="Auf diesen Geräten stempeln Sie ohne Anmeldung. Ein verlorenes Handy hier trennen: Es zeigt danach nichts mehr an und kann nicht mehr stempeln."
                action={
                    <a
                        href="/geraete/verbinden"
                        className={buttonClasses({ variant: 'outline' })}
                    >
                        Dieses Gerät verbinden
                    </a>
                }
            >
                <Panel>
                    <Table scrollLabel="Verbundene Geräte">
                        <TableHeader>
                            <TableRow>
                                <TableHead>Gerät</TableHead>
                                <TableHead>Zuletzt benutzt</TableHead>
                                <TableHead>Gültig bis</TableHead>
                                <TableHead>
                                    <span className="sr-only">Aktion</span>
                                </TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {devices.length === 0 ? (
                                <EmptyRow columns={4}>
                                    Kein Gerät verbunden.
                                </EmptyRow>
                            ) : (
                                devices.map((device) => (
                                    <TableRow key={device.id}>
                                        <TableCell>{device.label}</TableCell>
                                        <TableCell>
                                            {device.last_used_on
                                                ? dateNumeric(
                                                      device.last_used_on.slice(
                                                          0,
                                                          10,
                                                      ),
                                                  )
                                                : 'noch nie'}
                                        </TableCell>
                                        <TableCell>
                                            {dateNumeric(
                                                dateOf(device.expires_at),
                                            )}
                                        </TableCell>
                                        <TableCell className="text-right">
                                            <ConfirmButton
                                                label="Trennen"
                                                ariaLabel={`${device.label} trennen`}
                                                title={`${device.label} trennen?`}
                                                description="Noch nicht übertragene Buchungen bleiben auf dem Gerät, bis es wieder verbunden ist."
                                                confirmLabel="Trennen"
                                                run={(action) =>
                                                    action.run(
                                                        'DELETE',
                                                        `me/devices/${device.id}`,
                                                        {
                                                            done: 'Gerät getrennt',
                                                        },
                                                    )
                                                }
                                            />
                                        </TableCell>
                                    </TableRow>
                                ))
                            )}
                        </TableBody>
                    </Table>
                </Panel>
            </Section>
            <Section title="Arbeitsmodell">
                {schedule ? (
                    <p>
                        Pensum {schedule.workload_percent} %
                        {schedule.job_title ? ` als ${schedule.job_title}` : ''}
                        ,{' '}
                        {schedule.employment_group === 'teacher'
                            ? 'Lehrperson mit Jahresarbeitszeit'
                            : `Arbeitstage ${schedule.workdays.map((d) => WEEKDAYS[d - 1]).join(', ')}`}
                        , gültig ab {dateNumeric(schedule.valid_from)}. Etwas
                        stimmt nicht? Bitte bei der Schulverwaltung melden.
                    </p>
                ) : (
                    <p className="text-muted-foreground">
                        Noch kein Arbeitsmodell. Bitte bei der Schulverwaltung
                        melden.
                    </p>
                )}
            </Section>
            <PasskeySection {...security} />
            <Section title="Passwort ändern">
                <PasswordForm />
            </Section>
            <Section
                title="Meine Daten"
                description="Ihre Zeiten, Anträge, Abwesenheiten und Einstellungen als Datei. Wer Einsicht genommen oder einen Antrag entschieden hat, sagt Ihnen die Administration. Bitte die Datei sicher aufbewahren."
            >
                <a
                    href="/api/v1/me/export"
                    download="eduksx-time-meine-daten.json"
                    className={buttonClasses({
                        variant: 'outline',
                        className: 'w-fit',
                    })}
                >
                    Daten herunterladen
                </a>
            </Section>
        </AppLayout>
    );
}

function PasswordForm() {
    const form = useForm({
        current_password: '',
        password: '',
        password_confirmation: '',
    });
    const submit = (event: FormEvent): void => {
        event.preventDefault();
        form.put('/konto/passwort', { onFinish: () => form.reset() });
    };
    const field = (
        name: 'current_password' | 'password' | 'password_confirmation',
        label: string,
        autoComplete: string,
    ) => (
        <Field label={label} error={form.errors[name]} required>
            <Input
                type="password"
                autoComplete={autoComplete}
                value={form.data[name]}
                onChange={(e) => form.setData(name, e.target.value)}
            />
        </Field>
    );

    return (
        <form
            onSubmit={submit}
            noValidate
            className="flex max-w-md flex-col gap-4"
        >
            {field(
                'current_password',
                'Bisheriges Passwort',
                'current-password',
            )}
            {field('password', 'Neues Passwort', 'new-password')}
            {field(
                'password_confirmation',
                'Neues Passwort wiederholen',
                'new-password',
            )}
            <Button type="submit" className="w-fit" loading={form.processing}>
                Passwort ändern
            </Button>
        </form>
    );
}
