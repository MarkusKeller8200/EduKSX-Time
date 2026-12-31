import { usePage } from '@inertiajs/react';
import { Alert, Badge, Button, Field, Textarea } from '@eduksx/ui';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { ActionError, useAction } from '@/components/action-provider';
import type { Action } from '@/components/action-provider';
import { ConfirmButton, Panel, Section } from '@/components/kit';
import AppLayout from '@/layouts/app-layout';
import { dateShort } from '@/time/format';
import type { SharedProps } from '@/types/shared';

type Props = {
    version: { version: string; stage: string; build: string | null };
    core: string;
    php: string;
    database: string;
    timezone: string;
    retentionMonths: number;
    lastRetentionRun: string | null;
    isRetentionOverdue: boolean;
    openEvents: number;
    emergencyAccounts: { status: 'ok' | 'warning' | 'error'; text: string }[];
    passkeyDuty: {
        on_since: string | null;
        problems: string[];
        /** Der tägliche Lauf schaltet sie ein, sobald nichts mehr fehlt */
        is_automatic: boolean;
    };
    settings: { key: string; label: string; value: string | null }[];
};

/** Steckbrief der Instanz und Angaben fürs Impressum. */
export default function System(props: Props) {
    const { auth } = usePage<SharedProps>().props;
    const facts: [string, string][] = [
        [
            'Version',
            `${props.version.version} (${props.version.stage}${props.version.build ? `, ${props.version.build}` : ''})`,
        ],
        ['EduKSX-Core', props.core],
        ['PHP', props.php],
        [
            'Datenbank',
            props.database === 'pgsql' ? 'PostgreSQL' : props.database,
        ],
        ['Zeitzone', props.timezone],
        ['Aufbewahrung der Zeiten', `${props.retentionMonths} Monate`],
        [
            'Letzter Löschlauf',
            props.lastRetentionRun
                ? dateShort(props.lastRetentionRun.slice(0, 10))
                : 'noch keiner',
        ],
        ['Ereignisse in der Warteschlange', String(props.openEvents)],
    ];

    return (
        <AppLayout title="System">
            {props.isRetentionOverdue ? (
                <Alert variant="warning" title="Der Löschlauf ist überfällig">
                    Abgelaufene Daten werden jede Nacht gelöscht. Seit mehr als
                    zwei Tagen ist das nicht passiert. Bitte den Betrieb
                    informieren.
                </Alert>
            ) : null}
            <Section title="Steckbrief">
                <Panel>
                    <dl className="divide-y divide-border">
                        {facts.map(([label, value]) => (
                            <div
                                key={label}
                                className="flex flex-wrap justify-between gap-2 px-4 py-2.5"
                            >
                                <dt className="text-muted-foreground">
                                    {label}
                                </dt>
                                <dd className="font-medium">{value}</dd>
                            </div>
                        ))}
                    </dl>
                </Panel>
            </Section>
            <Section
                title="Notfallkonten und Meldungen"
                description="Zwei Konten ohne Person für den Ausfall der Anmeldung, eingerichtet und geändert nur auf dem Server. Dazu der Versand von Meldungen."
            >
                <Panel>
                    <ul className="divide-y divide-border">
                        {props.emergencyAccounts.map(({ status, text }) => (
                            <li
                                key={text}
                                className="flex flex-wrap items-center gap-2 px-4 py-2.5"
                            >
                                <Badge
                                    variant={
                                        status === 'ok' ? 'success' : 'warning'
                                    }
                                >
                                    {status === 'ok' ? 'In Ordnung' : 'Prüfen'}
                                </Badge>
                                <span className="min-w-0 break-words">
                                    {text}
                                </span>
                            </li>
                        ))}
                    </ul>
                </Panel>
            </Section>
            <PasskeyDuty
                duty={props.passkeyDuty}
                canWrite={auth?.can['system.write'] ?? false}
            />
            <Section
                title="Impressum"
                description="Diese Angaben sind öffentlich. Bitte nur Funktionsadressen der Schule eintragen, keine privaten."
            >
                <ImprintForm
                    settings={props.settings}
                    canWrite={auth?.can['system.write'] ?? false}
                />
            </Section>
        </AppLayout>
    );
}

/** Passkey-Pflicht für alle Konten (KONZEPT-ANMELDUNG §3d). */
function PasskeyDuty({
    duty,
    canWrite,
}: {
    duty: Props['passkeyDuty'];
    canWrite: boolean;
}) {
    const isOn = duty.on_since !== null;
    const run = (value: boolean) => (action: Action) =>
        action.run('PUT', 'org/passkey-requirement', {
            body: { is_on: value },
            done: value
                ? 'Passkey-Pflicht eingeschaltet'
                : 'Passkey-Pflicht ausgeschaltet',
        });

    return (
        <Section
            title="Passkey-Pflicht"
            description="Alle Konten melden sich mit einem Passkey an. Nach dem Einschalten bleiben 30 Tage zum Einrichten, mit erhöhten Rechten 7. Danach öffnet das Passwort allein nichts mehr; 90 Tage später sperrt der tägliche Lauf Konten ohne Passkey. Ausnahmen erteilen Sie unter «Konten»."
        >
            <p>
                <Badge variant={isOn ? 'success' : 'secondary'}>
                    {isOn ? 'Eingeschaltet' : 'Ausgeschaltet'}
                </Badge>{' '}
                {duty.on_since
                    ? `seit ${dateShort(duty.on_since)}`
                    : duty.problems.length === 0 && duty.is_automatic
                      ? 'Alles ist bereit. Der tägliche Lauf schaltet sie in der nächsten Nacht ein.'
                      : null}
            </p>
            {duty.problems.length > 0 ? (
                <Alert
                    variant="warning"
                    title={
                        isOn
                            ? 'Bitte beheben'
                            : 'Vor dem Einschalten fehlt noch etwas'
                    }
                >
                    <ul className="list-disc pl-5">
                        {duty.problems.map((problem) => (
                            <li key={problem}>{problem}</li>
                        ))}
                    </ul>
                </Alert>
            ) : null}
            {canWrite && (isOn || duty.problems.length === 0) ? (
                <div>
                    <ConfirmButton
                        label={isOn ? 'Ausschalten' : 'Einschalten'}
                        title={`Passkey-Pflicht ${isOn ? 'ausschalten' : 'einschalten'}?`}
                        description={
                            isOn
                                ? 'Alle erhalten eine Mail. Eingerichtete Passkeys gelten weiter. Beim nächsten Einschalten beginnen die Fristen neu.'
                                : 'Alle erhalten eine Mail mit der Frist. Bitte vorher klären, wer einen Sicherheitsschlüssel der Schule braucht.'
                        }
                        confirmLabel={isOn ? 'Ausschalten' : 'Einschalten'}
                        tone={isOn ? 'destructive' : 'default'}
                        run={run(!isOn)}
                    />
                </div>
            ) : null}
        </Section>
    );
}

function ImprintForm({
    settings,
    canWrite,
}: {
    settings: Props['settings'];
    canWrite: boolean;
}) {
    const [data, setData] = useState<Record<string, string>>(() =>
        Object.fromEntries(
            settings.map(({ key, value }) => [
                key.replace('imprint.', ''),
                value ?? '',
            ]),
        ),
    );
    const action = useAction();
    const submit = (event: FormEvent): void => {
        event.preventDefault();
        void action.run('PUT', 'org/imprint', {
            body: data,
            done: 'Impressum gespeichert',
        });
    };

    return (
        <form
            onSubmit={submit}
            className="flex max-w-xl flex-col gap-4"
            noValidate
        >
            <ActionError action={action} />
            {settings.map(({ key, label }) => {
                const field = key.replace('imprint.', '');

                return (
                    <Field key={key} label={label} error={action.errors[field]}>
                        <Textarea
                            rows={field === 'address' ? 3 : 1}
                            readOnly={!canWrite}
                            value={data[field]}
                            onChange={(e) =>
                                setData({ ...data, [field]: e.target.value })
                            }
                        />
                    </Field>
                );
            })}
            {canWrite ? (
                <Button type="submit" className="w-fit" loading={action.isBusy}>
                    Speichern
                </Button>
            ) : null}
        </form>
    );
}
