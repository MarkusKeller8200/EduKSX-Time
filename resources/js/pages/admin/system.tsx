import { usePage } from '@inertiajs/react';
import { Alert, Button, Field, Textarea } from '@eduksx/ui';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { ActionError, useAction } from '@/components/action-provider';
import { Panel, Section } from '@/components/kit';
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
    openEvents: number;
    settings: { key: string; label: string; value: string | null }[];
};

/** Steckbrief der Instanz und Angaben fürs Impressum. */
export default function System(props: Props) {
    const { auth } = usePage<SharedProps>().props;
    const [openedAt] = useState(() => Date.now());
    const isOverdue =
        props.lastRetentionRun !== null &&
        openedAt - Date.parse(props.lastRetentionRun) > 2 * 86_400_000;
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
            {isOverdue ? (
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
