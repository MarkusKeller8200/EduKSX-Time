import { router } from '@inertiajs/react';
import {
    EmptyState,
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
    Figures,
    FormDialog,
    Panel,
    Section,
} from '@/components/kit';
import AppLayout from '@/layouts/app-layout';
import { balance, dateNumeric, days, duration, period } from '@/time/format';
import { ANNUAL_CATEGORY } from '@/time/labels';
import type {
    AnnualCategory,
    AnnualEntry,
    AnnualPlan,
    AnnualSummary,
} from '@/time/types';

type Props = {
    plans: AnnualPlan[];
    summary: AnnualSummary | null;
    entries: AnnualEntry[];
    today: string;
};

/** Jahresarbeitszeit der Lehrpersonen mit vier Tätigkeitsbereichen (TIM-F-17). */
export default function AnnualPage({ plans, summary, entries, today }: Props) {
    if (!summary) {
        return (
            <AppLayout title="Jahresarbeitszeit">
                <EmptyState
                    title="Kein Jahresplan"
                    description="Die Jahresarbeitszeit gilt für Lehrpersonen. Den Plan erfasst die Schulverwaltung."
                />
            </AppLayout>
        );
    }
    const { plan } = summary;
    const isRunning = today <= plan.ends_on;

    return (
        <AppLayout
            title="Jahresarbeitszeit"
            lead="Arbeit in den vier Tätigkeitsbereichen des neu definierten Berufsauftrags. Erfasst wird die Dauer, nicht die Uhrzeit."
            actions={
                <EntryForm
                    today={today < plan.ends_on ? today : plan.ends_on}
                    from={plan.starts_on}
                />
            }
        >
            {plans.length > 1 ? (
                <div className="max-w-72">
                    <Field label="Schuljahr">
                        <NativeSelect
                            value={plan.id}
                            onChange={(e) =>
                                router.get('/jahr', { plan: e.target.value })
                            }
                        >
                            {plans.map((p) => (
                                <option key={p.id} value={p.id}>
                                    {period(p.starts_on, p.ends_on)}
                                </option>
                            ))}
                        </NativeSelect>
                    </Field>
                </div>
            ) : null}
            <Figures
                items={[
                    {
                        label: 'Ist',
                        value: duration(summary.actual_minutes),
                    },
                    {
                        label: 'Soll im Schuljahr',
                        value: duration(summary.target_minutes),
                        hint:
                            summary.reduction_days > 0
                                ? `gekürzt um ${days(summary.reduction_days)} Abwesenheit`
                                : undefined,
                    },
                    ...(isRunning
                        ? [
                              {
                                  label: 'Noch offen',
                                  value: duration(
                                      Math.max(0, -summary.balance_minutes),
                                  ),
                                  hint: `mit Übertrag ${balance(plan.carried_minutes)}`,
                              },
                          ]
                        : [
                              {
                                  label: 'Saldo',
                                  value: balance(summary.balance_minutes),
                                  hint: `mit Übertrag ${balance(plan.carried_minutes)}`,
                              },
                              {
                                  label: 'Übertrag ins nächste Jahr',
                                  value: balance(summary.carry_next_minutes),
                                  hint: 'innerhalb der erlaubten Grenzen',
                              },
                          ]),
                ]}
            />
            <Section title="Tätigkeitsbereiche">
                <Panel className="flex flex-col divide-y divide-border">
                    {summary.categories.map((row) => {
                        const share =
                            row.target_minutes > 0
                                ? Math.round(
                                      (row.actual_minutes * 100) /
                                          row.target_minutes,
                                  )
                                : 0;

                        return (
                            <div
                                key={row.category}
                                className="flex flex-col gap-1.5 px-4 py-3"
                            >
                                <div className="flex justify-between gap-3">
                                    <span className="font-medium">
                                        {row.label}
                                    </span>
                                    <span className="tabular-nums">
                                        {duration(row.actual_minutes)} von{' '}
                                        {duration(row.target_minutes)} ({share}{' '}
                                        %)
                                    </span>
                                </div>
                                <div
                                    className="h-2 overflow-hidden rounded-full bg-muted"
                                    aria-hidden="true"
                                >
                                    <div
                                        className="h-full rounded-full bg-success"
                                        style={{
                                            width: `${Math.min(100, share)}%`,
                                        }}
                                    />
                                </div>
                            </div>
                        );
                    })}
                </Panel>
            </Section>
            <Section title="Erfasste Arbeit">
                <Panel>
                    <Table scrollLabel="Erfasste Arbeit">
                        <TableHeader>
                            <TableRow>
                                <TableHead>Tag</TableHead>
                                <TableHead>Bereich</TableHead>
                                <TableHead numeric>Dauer</TableHead>
                                <TableHead>
                                    <span className="sr-only">Aktion</span>
                                </TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {entries.length === 0 ? (
                                <EmptyRow columns={4}>
                                    Noch nichts erfasst.
                                </EmptyRow>
                            ) : (
                                entries.map((entry) => (
                                    <TableRow key={entry.id}>
                                        <TableCell className="whitespace-nowrap">
                                            {dateNumeric(entry.worked_on)}
                                        </TableCell>
                                        <TableCell>
                                            {ANNUAL_CATEGORY[entry.category]}
                                            {entry.remark ? (
                                                <span className="block text-xs text-muted-foreground">
                                                    {entry.remark}
                                                </span>
                                            ) : null}
                                        </TableCell>
                                        <TableCell numeric>
                                            {duration(entry.minutes)}
                                        </TableCell>
                                        <TableCell className="text-right">
                                            <ConfirmButton
                                                label="Löschen"
                                                ariaLabel={`Eintrag vom ${dateNumeric(entry.worked_on)} löschen`}
                                                title="Eintrag löschen?"
                                                description={`${dateNumeric(entry.worked_on)}, ${ANNUAL_CATEGORY[entry.category]}, ${duration(entry.minutes)}`}
                                                confirmLabel="Löschen"
                                                run={(action) =>
                                                    action.run(
                                                        'DELETE',
                                                        `me/annual-work-entries/${entry.id}`,
                                                        {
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
        </AppLayout>
    );
}

function EntryForm({ today, from }: { today: string; from: string }) {
    const empty = {
        worked_on: today,
        category: 'teaching' as AnnualCategory,
        minutes: null as number | null,
        remark: '',
    };
    const [data, setData] = useState(empty);

    return (
        <FormDialog
            label="Arbeit erfassen"
            title="Arbeit erfassen"
            size="default"
            onOpen={() => setData({ ...empty, category: data.category })}
            save={(action) =>
                action.run('POST', 'me/annual-work-entries', {
                    body: { ...data, remark: data.remark.trim() || null },
                    done: 'Arbeit erfasst',
                })
            }
        >
            {({ errors }) => (
                <>
                    <Field label="Tag" required error={errors.worked_on}>
                        <Input
                            type="date"
                            min={from}
                            max={today}
                            value={data.worked_on}
                            onChange={(e) =>
                                setData({ ...data, worked_on: e.target.value })
                            }
                        />
                    </Field>
                    <Field
                        label="Tätigkeitsbereich"
                        required
                        error={errors.category}
                    >
                        <NativeSelect
                            value={data.category}
                            onChange={(e) =>
                                setData({
                                    ...data,
                                    category: e.target.value as AnnualCategory,
                                })
                            }
                        >
                            {Object.entries(ANNUAL_CATEGORY).map(
                                ([key, label]) => (
                                    <option key={key} value={key}>
                                        {label}
                                    </option>
                                ),
                            )}
                        </NativeSelect>
                    </Field>
                    <DurationField
                        label="Dauer"
                        required
                        error={errors.minutes}
                        value={data.minutes}
                        onChange={(minutes) => setData({ ...data, minutes })}
                    />
                    <Field
                        label="Bemerkung"
                        hint="Freiwillig, ohne Namen von Lernenden"
                        error={errors.remark}
                    >
                        <Input
                            maxLength={120}
                            value={data.remark}
                            onChange={(e) =>
                                setData({ ...data, remark: e.target.value })
                            }
                        />
                    </Field>
                </>
            )}
        </FormDialog>
    );
}
