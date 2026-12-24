import {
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
import {
    ConfirmButton,
    DurationField,
    EmptyRow,
    FormDialog,
    Panel,
    Section,
} from '@/components/kit';
import ScheduleForm from '@/components/schedule-form';
import AppLayout from '@/layouts/app-layout';
import { etagOf } from '@/lib/api';
import {
    balance,
    dateNumeric,
    days,
    duration,
    period,
    WEEKDAYS,
} from '@/time/format';
import { ANNUAL_CATEGORY } from '@/time/labels';
import type { AnnualPlan, Schedule } from '@/time/types';

type Supervisor = {
    id: string;
    supervisor_name: string;
    valid_from: string;
    valid_until: string | null;
    lock_version: number;
};
type Entitlement = {
    id: string;
    year: number;
    entitlement_days: number;
    carried_over_days: number;
    lock_version: number;
};
type Adjustment = {
    id: string;
    effective_on: string;
    adjustment_kind: 'opening' | 'correction';
    minutes: number;
    reason: string;
    lock_version: number;
};
type Props = {
    person: { id: string; name: string; is_active: boolean };
    schedules: Schedule[];
    supervisors: Supervisor[];
    entitlements: Entitlement[];
    adjustments: Adjustment[];
    annualPlans: AnnualPlan[];
    candidates: { id: string; name: string }[];
    today: string;
    year: number;
    defaultVacationDays: number;
};

const range = (from: string, until: string | null): string =>
    until ? period(from, until) : `ab ${dateNumeric(from)}`;

/** Eine Person in der Verwaltung: alles, was ihr Soll und ihre Guthaben bestimmt. */
export default function PersonPage(props: Props) {
    const { person, schedules, supervisors, entitlements, adjustments, today } =
        props;
    const isTeacher = schedules.some((s) => s.employment_group === 'teacher');

    return (
        <AppLayout
            title={person.name}
            back={{ href: '/verwaltung/personen', label: 'Personen' }}
            lead={person.is_active ? undefined : 'Das Konto ist gesperrt.'}
        >
            <Section
                title="Arbeitsmodell"
                description="Vergangene Tage rechnen immer mit dem Modell, das damals galt."
                action={<ScheduleForm userId={person.id} today={today} />}
            >
                <Panel>
                    <Table scrollLabel="Arbeitsmodelle">
                        <TableHeader>
                            <TableRow>
                                <TableHead>Gültig</TableHead>
                                <TableHead numeric>Pensum</TableHead>
                                <TableHead>Arbeitstage</TableHead>
                                <TableHead>
                                    <span className="sr-only">Aktion</span>
                                </TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {schedules.length === 0 ? (
                                <EmptyRow columns={4}>
                                    Noch kein Arbeitsmodell. Ohne Modell gibt es
                                    kein Soll.
                                </EmptyRow>
                            ) : (
                                schedules.map((s) => (
                                    <TableRow key={s.id}>
                                        <TableCell>
                                            {range(s.valid_from, s.valid_until)}
                                            {s.job_title ? (
                                                <span className="block text-xs text-muted-foreground">
                                                    {s.job_title}
                                                </span>
                                            ) : null}
                                        </TableCell>
                                        <TableCell numeric>
                                            {s.workload_percent} %
                                        </TableCell>
                                        <TableCell>
                                            {s.employment_group === 'teacher'
                                                ? 'Jahresarbeitszeit'
                                                : s.workdays
                                                      .map(
                                                          (d) =>
                                                              WEEKDAYS[d - 1],
                                                      )
                                                      .join(', ')}
                                            {s.daily_target_minutes
                                                ? `, ${duration(s.daily_target_minutes)} je Tag`
                                                : ''}
                                            {s.is_off_in_school_holidays ? (
                                                <span className="block text-xs text-muted-foreground">
                                                    in den Schulferien frei
                                                </span>
                                            ) : null}
                                        </TableCell>
                                        <TableCell className="text-right whitespace-nowrap">
                                            <ScheduleForm
                                                userId={person.id}
                                                today={today}
                                                schedule={s}
                                            />
                                            <ConfirmButton
                                                label="Löschen"
                                                variant="ghost"
                                                ariaLabel={`Arbeitsmodell ${range(s.valid_from, s.valid_until)} löschen`}
                                                title="Arbeitsmodell löschen?"
                                                description="Die Tage haben danach kein Soll mehr. Geht nur, solange kein Monat eingereicht ist."
                                                confirmLabel="Löschen"
                                                run={(action) =>
                                                    action.run(
                                                        'DELETE',
                                                        `org/work-schedules/${s.id}`,
                                                        {
                                                            etag: etagOf(s),
                                                            done: 'Arbeitsmodell gelöscht',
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

            <Section
                title="Vorgesetzte Person"
                description="Sieht die Monate, bewilligt Abwesenheiten und Korrekturen und visiert."
                action={<SupervisorForm {...props} />}
            >
                <Panel>
                    <Table scrollLabel="Vorgesetzte Personen">
                        <TableHeader>
                            <TableRow>
                                <TableHead>Name</TableHead>
                                <TableHead>Gültig</TableHead>
                                <TableHead>
                                    <span className="sr-only">Aktion</span>
                                </TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {supervisors.length === 0 ? (
                                <EmptyRow columns={3}>
                                    Noch niemand zugeteilt. Anträge bleiben
                                    liegen, bis jemand zugeteilt ist.
                                </EmptyRow>
                            ) : (
                                supervisors.map((s) => (
                                    <TableRow key={s.id}>
                                        <TableCell>
                                            {s.supervisor_name}
                                        </TableCell>
                                        <TableCell>
                                            {range(s.valid_from, s.valid_until)}
                                        </TableCell>
                                        <TableCell className="text-right">
                                            {!s.valid_until ||
                                            s.valid_until >= today ? (
                                                <ConfirmButton
                                                    label="Beenden"
                                                    ariaLabel={`Zuteilung ${s.supervisor_name} beenden`}
                                                    title={`Zuteilung an ${s.supervisor_name} beenden?`}
                                                    description="Ab sofort sieht diese Person die Zeiten nicht mehr."
                                                    confirmLabel="Beenden"
                                                    run={(action) =>
                                                        action.run(
                                                            'DELETE',
                                                            `org/supervisor-assignments/${s.id}`,
                                                            {
                                                                etag: etagOf(s),
                                                                done: 'Zuteilung beendet',
                                                            },
                                                        )
                                                    }
                                                />
                                            ) : null}
                                        </TableCell>
                                    </TableRow>
                                ))
                            )}
                        </TableBody>
                    </Table>
                </Panel>
            </Section>

            <Section title="Ferien" action={<EntitlementForm {...props} />}>
                <Panel>
                    <Table scrollLabel="Ferienanspruch je Jahr">
                        <TableHeader>
                            <TableRow>
                                <TableHead>Jahr</TableHead>
                                <TableHead numeric>Anspruch</TableHead>
                                <TableHead numeric>Übertrag</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {entitlements.length === 0 ? (
                                <EmptyRow columns={3}>
                                    Noch kein Anspruch erfasst.
                                </EmptyRow>
                            ) : (
                                entitlements.map((e) => (
                                    <TableRow key={e.id}>
                                        <TableCell>{e.year}</TableCell>
                                        <TableCell numeric>
                                            {days(e.entitlement_days)}
                                        </TableCell>
                                        <TableCell numeric>
                                            {days(e.carried_over_days)}
                                        </TableCell>
                                    </TableRow>
                                ))
                            )}
                        </TableBody>
                    </Table>
                </Panel>
            </Section>

            <Section
                title="Vortrag und Ausgleich"
                description="Saldo beim Start von EduKSX-Time und spätere Ausgleiche, z. B. ausbezahlte Stunden."
                action={<AdjustmentForm {...props} />}
            >
                <Panel>
                    <Table scrollLabel="Vortrag und Ausgleich">
                        <TableHeader>
                            <TableRow>
                                <TableHead>Datum</TableHead>
                                <TableHead>Grund</TableHead>
                                <TableHead numeric>Zeit</TableHead>
                                <TableHead>
                                    <span className="sr-only">Aktion</span>
                                </TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {adjustments.length === 0 ? (
                                <EmptyRow columns={4}>
                                    Kein Vortrag, kein Ausgleich.
                                </EmptyRow>
                            ) : (
                                adjustments.map((a) => (
                                    <TableRow key={a.id}>
                                        <TableCell>
                                            {dateNumeric(a.effective_on)}
                                        </TableCell>
                                        <TableCell>
                                            {a.adjustment_kind === 'opening'
                                                ? 'Saldovortrag'
                                                : 'Ausgleich'}
                                            <span className="block text-xs text-muted-foreground">
                                                {a.reason}
                                            </span>
                                        </TableCell>
                                        <TableCell numeric>
                                            {balance(a.minutes)}
                                        </TableCell>
                                        <TableCell className="text-right">
                                            <ConfirmButton
                                                label="Löschen"
                                                ariaLabel={`${a.reason} vom ${dateNumeric(a.effective_on)} löschen`}
                                                title="Eintrag löschen?"
                                                description={`${balance(a.minutes)} am ${dateNumeric(a.effective_on)}`}
                                                confirmLabel="Löschen"
                                                run={(action) =>
                                                    action.run(
                                                        'DELETE',
                                                        `org/balance-adjustments/${a.id}`,
                                                        {
                                                            etag: etagOf(a),
                                                            done: 'Eintrag gelöscht',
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

            {isTeacher ? <AnnualPlans {...props} /> : null}
        </AppLayout>
    );
}

function SupervisorForm({ person, candidates, today }: Props) {
    const [data, setData] = useState({ supervisor_id: '', valid_from: today });

    return (
        <FormDialog
            label="Zuteilen"
            title="Vorgesetzte Person zuteilen"
            description="Sich selbst kann niemand zuteilen, auch nicht als Verwaltung."
            variant="outline"
            onOpen={() => setData({ supervisor_id: '', valid_from: today })}
            save={(action) =>
                action.run('POST', 'org/supervisor-assignments', {
                    body: { ...data, user_id: person.id },
                    done: 'Zugeteilt',
                })
            }
        >
            {({ errors }) => (
                <>
                    <Field label="Person" required error={errors.supervisor_id}>
                        <NativeSelect
                            placeholder="Bitte wählen"
                            value={data.supervisor_id}
                            onChange={(e) =>
                                setData({
                                    ...data,
                                    supervisor_id: e.target.value,
                                })
                            }
                        >
                            {candidates.map((c) => (
                                <option key={c.id} value={c.id}>
                                    {c.name}
                                </option>
                            ))}
                        </NativeSelect>
                    </Field>
                    <Field label="Ab" required error={errors.valid_from}>
                        <Input
                            type="date"
                            value={data.valid_from}
                            onChange={(e) =>
                                setData({ ...data, valid_from: e.target.value })
                            }
                        />
                    </Field>
                </>
            )}
        </FormDialog>
    );
}

function EntitlementForm({
    person,
    entitlements,
    year,
    defaultVacationDays,
}: Props) {
    const valuesOf = (y: number) => {
        const current = entitlements.find((e) => e.year === y);

        return {
            year: y,
            entitlement_days: String(
                current?.entitlement_days ?? defaultVacationDays,
            ),
            carried_over_days: String(current?.carried_over_days ?? 0),
        };
    };
    const [data, setData] = useState(() => valuesOf(year));

    return (
        <FormDialog
            label="Anspruch setzen"
            title="Ferienanspruch setzen"
            variant="outline"
            onOpen={() => setData(valuesOf(year))}
            save={(action) =>
                action.run('PUT', 'org/vacation-entitlements', {
                    body: {
                        user_id: person.id,
                        year: data.year,
                        entitlement_days: Number(
                            data.entitlement_days.replace(',', '.'),
                        ),
                        carried_over_days: Number(
                            data.carried_over_days.replace(',', '.'),
                        ),
                    },
                    done: 'Anspruch gespeichert',
                })
            }
        >
            {({ errors }) => (
                <>
                    <Field label="Jahr" error={errors.year}>
                        <NativeSelect
                            value={String(data.year)}
                            onChange={(e) =>
                                setData(valuesOf(Number(e.target.value)))
                            }
                        >
                            {[year - 1, year, year + 1].map((y) => (
                                <option key={y} value={y}>
                                    {y}
                                </option>
                            ))}
                        </NativeSelect>
                    </Field>
                    <Field
                        label="Anspruch in Tagen"
                        required
                        hint="Bezogen auf ganze Arbeitstage dieser Person, halbe Tage möglich"
                        error={errors.entitlement_days}
                    >
                        <Input
                            inputMode="decimal"
                            value={data.entitlement_days}
                            onChange={(e) =>
                                setData({
                                    ...data,
                                    entitlement_days: e.target.value,
                                })
                            }
                        />
                    </Field>
                    <Field
                        label="Übertrag aus dem Vorjahr"
                        error={errors.carried_over_days}
                    >
                        <Input
                            inputMode="text"
                            value={data.carried_over_days}
                            onChange={(e) =>
                                setData({
                                    ...data,
                                    carried_over_days: e.target.value,
                                })
                            }
                        />
                    </Field>
                </>
            )}
        </FormDialog>
    );
}

function AdjustmentForm({ person, adjustments, today }: Props) {
    const empty = {
        adjustment_kind: adjustments.some(
            (a) => a.adjustment_kind === 'opening',
        )
            ? 'correction'
            : 'opening',
        effective_on: today,
        minutes: null as number | null,
        reason: '',
    };
    const [data, setData] = useState(empty);

    return (
        <FormDialog
            label="Erfassen"
            title="Vortrag oder Ausgleich"
            variant="outline"
            onOpen={() => setData(empty)}
            save={(action) =>
                action.run('POST', 'org/balance-adjustments', {
                    body: { ...data, user_id: person.id },
                    done: 'Gespeichert',
                })
            }
        >
            {({ errors }) => (
                <>
                    <Field label="Art" error={errors.adjustment_kind}>
                        <NativeSelect
                            value={data.adjustment_kind}
                            onChange={(e) =>
                                setData({
                                    ...data,
                                    adjustment_kind: e.target.value,
                                })
                            }
                        >
                            <option value="opening">
                                Saldovortrag beim Start
                            </option>
                            <option value="correction">Ausgleich</option>
                        </NativeSelect>
                    </Field>
                    <Field label="Datum" required error={errors.effective_on}>
                        <Input
                            type="date"
                            value={data.effective_on}
                            onChange={(e) =>
                                setData({
                                    ...data,
                                    effective_on: e.target.value,
                                })
                            }
                        />
                    </Field>
                    <DurationField
                        label="Zeit"
                        required
                        hint="Minusstunden mit −, z. B. −4:30"
                        error={errors.minutes}
                        value={data.minutes}
                        onChange={(minutes) => setData({ ...data, minutes })}
                    />
                    <Field
                        label="Grund"
                        required
                        error={errors.reason}
                        hint="Die Person sieht diesen Text."
                    >
                        <Input
                            maxLength={300}
                            value={data.reason}
                            onChange={(e) =>
                                setData({ ...data, reason: e.target.value })
                            }
                        />
                    </Field>
                </>
            )}
        </FormDialog>
    );
}

function AnnualPlans({ person, annualPlans, today }: Props) {
    return (
        <Section
            title="Jahresplan"
            description="Soll je Tätigkeitsbereich für ein Schuljahr."
            action={<AnnualPlanForm userId={person.id} today={today} />}
        >
            <Panel>
                <Table scrollLabel="Jahrespläne">
                    <TableHeader>
                        <TableRow>
                            <TableHead>Schuljahr</TableHead>
                            {Object.values(ANNUAL_CATEGORY).map((label) => (
                                <TableHead key={label} numeric>
                                    {label}
                                </TableHead>
                            ))}
                            <TableHead numeric>Übertrag</TableHead>
                            <TableHead>
                                <span className="sr-only">Aktion</span>
                            </TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {annualPlans.length === 0 ? (
                            <EmptyRow columns={7}>
                                Noch kein Jahresplan.
                            </EmptyRow>
                        ) : (
                            annualPlans.map((plan) => (
                                <TableRow key={plan.id}>
                                    <TableCell>
                                        {period(plan.starts_on, plan.ends_on)}
                                    </TableCell>
                                    <TableCell numeric>
                                        {duration(plan.teaching_minutes)}
                                    </TableCell>
                                    <TableCell numeric>
                                        {duration(plan.school_minutes)}
                                    </TableCell>
                                    <TableCell numeric>
                                        {duration(plan.collaboration_minutes)}
                                    </TableCell>
                                    <TableCell numeric>
                                        {duration(plan.training_minutes)}
                                    </TableCell>
                                    <TableCell numeric>
                                        {balance(plan.carried_minutes)}
                                    </TableCell>
                                    <TableCell className="text-right">
                                        <AnnualPlanForm
                                            userId={person.id}
                                            today={today}
                                            plan={plan}
                                        />
                                    </TableCell>
                                </TableRow>
                            ))
                        )}
                    </TableBody>
                </Table>
            </Panel>
        </Section>
    );
}

function AnnualPlanForm({
    userId,
    today,
    plan,
}: {
    userId: string;
    today: string;
    plan?: AnnualPlan;
}) {
    // Schuljahr im Kanton Zürich: 1. August bis 31. Juli
    const start =
        Number(today.slice(0, 4)) - (today.slice(5) < '08-01' ? 1 : 0);
    const initial = {
        starts_on: plan?.starts_on ?? `${start}-08-01`,
        ends_on: plan?.ends_on ?? `${start + 1}-07-31`,
        teaching_minutes: plan?.teaching_minutes ?? null,
        school_minutes: plan?.school_minutes ?? null,
        collaboration_minutes: plan?.collaboration_minutes ?? null,
        training_minutes: plan?.training_minutes ?? null,
        carried_minutes: plan?.carried_minutes ?? 0,
    };
    const [data, setData] =
        useState<Record<keyof typeof initial, string | number | null>>(initial);
    const minutes = (key: keyof typeof initial): number | null =>
        data[key] as number | null;

    return (
        <FormDialog
            label={plan ? 'Ändern' : 'Neuer Jahresplan'}
            ariaLabel={
                plan ? `Jahresplan ab ${plan.starts_on} ändern` : undefined
            }
            title={plan ? 'Jahresplan ändern' : 'Neuer Jahresplan'}
            variant={plan ? 'ghost' : 'outline'}
            onOpen={() => setData(initial)}
            save={(action) =>
                action.run('PUT', 'org/annual-plans', {
                    body: { ...data, user_id: userId },
                    done: 'Jahresplan gespeichert',
                })
            }
        >
            {({ errors }) => (
                <div className="grid gap-4 sm:grid-cols-2">
                    {(['starts_on', 'ends_on'] as const).map((key) => (
                        <Field
                            key={key}
                            label={key === 'starts_on' ? 'Beginn' : 'Ende'}
                            required
                            error={errors[key]}
                        >
                            <Input
                                type="date"
                                // Beginn ist der Schlüssel des Plans
                                disabled={Boolean(plan) && key === 'starts_on'}
                                value={String(data[key])}
                                onChange={(e) =>
                                    setData({ ...data, [key]: e.target.value })
                                }
                            />
                        </Field>
                    ))}
                    {(
                        [
                            ['teaching_minutes', 'Unterricht'],
                            ['school_minutes', 'Schule'],
                            ['collaboration_minutes', 'Zusammenarbeit'],
                            ['training_minutes', 'Weiterbildung'],
                            ['carried_minutes', 'Übertrag aus dem Vorjahr'],
                        ] as const
                    ).map(([key, label]) => (
                        <DurationField
                            key={key}
                            label={label}
                            required
                            hint={
                                key === 'carried_minutes'
                                    ? 'Minus möglich'
                                    : 'Stunden'
                            }
                            error={errors[key]}
                            value={minutes(key)}
                            onChange={(value) =>
                                setData({ ...data, [key]: value })
                            }
                        />
                    ))}
                </div>
            )}
        </FormDialog>
    );
}
