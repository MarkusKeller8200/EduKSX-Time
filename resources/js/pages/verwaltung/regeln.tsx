import {
    Badge,
    Button,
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
import {
    ConfirmButton,
    DurationField,
    FormDialog,
    Panel,
} from '@/components/kit';
import AppLayout from '@/layouts/app-layout';
import { etagOf } from '@/lib/api';
import { dateNumeric, duration } from '@/time/format';
import type { Rule } from '@/time/types';

/** Arbeitszeitregeln mit Gültigkeit ab Datum (TIM-F-04, TIM-NF-02): Vergangenes rechnet mit der damaligen Regel. */
export default function Rules({
    rules,
    today,
}: {
    rules: Rule[];
    today: string;
}) {
    const active = rules.find((rule) => rule.valid_from <= today);

    return (
        <AppLayout
            title="Regeln"
            lead="Eine Änderung gilt ab ihrem Datum. Vergangene Tage behalten ihr Ergebnis. Bitte die Werte mit der Personalabteilung abstimmen."
            actions={<RuleForm today={today} template={rules[0]} />}
        >
            <Panel>
                <Table scrollLabel="Regeln">
                    <TableHeader>
                        <TableRow>
                            <TableHead>Gültig ab</TableHead>
                            <TableHead numeric>Soll bei 100 %</TableHead>
                            <TableHead>Gesetzliche Pause</TableHead>
                            <TableHead>Rückgängig</TableHead>
                            <TableHead>Nachtragen</TableHead>
                            <TableHead>
                                <span className="sr-only">Aktion</span>
                            </TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {rules.map((rule) => (
                            <TableRow key={rule.id}>
                                <TableCell>
                                    {dateNumeric(rule.valid_from)}
                                    {rule.id === active?.id ? (
                                        <Badge
                                            variant="success"
                                            className="ml-2"
                                        >
                                            gilt heute
                                        </Badge>
                                    ) : null}
                                </TableCell>
                                <TableCell numeric>
                                    {duration(rule.daily_target_minutes)}
                                </TableCell>
                                <TableCell>
                                    {rule.break_steps.length === 0
                                        ? 'keine'
                                        : rule.break_steps
                                              .map(
                                                  (s) =>
                                                      `${s.break_minutes} Minuten nach ${duration(s.after_minutes)}`,
                                              )
                                              .join(', ')}
                                </TableCell>
                                <TableCell>
                                    {rule.undo_seconds} Sekunden
                                </TableCell>
                                <TableCell>
                                    {rule.max_backdate_days} Tage
                                </TableCell>
                                <TableCell className="text-right whitespace-nowrap">
                                    <RuleForm today={today} rule={rule} />
                                    {rules.length > 1 ? (
                                        <ConfirmButton
                                            label="Löschen"
                                            variant="ghost"
                                            ariaLabel={`Regel ab ${dateNumeric(rule.valid_from)} löschen`}
                                            title="Regel löschen?"
                                            description="Ab diesem Datum gilt wieder die Regel davor."
                                            confirmLabel="Löschen"
                                            run={(action) =>
                                                action.run(
                                                    'DELETE',
                                                    `org/working-time-rules/${rule.id}`,
                                                    {
                                                        etag: etagOf(rule),
                                                        done: 'Regel gelöscht',
                                                    },
                                                )
                                            }
                                        />
                                    ) : null}
                                </TableCell>
                            </TableRow>
                        ))}
                    </TableBody>
                </Table>
            </Panel>
        </AppLayout>
    );
}

type StepRow = { key: number; after: number | null; pause: string };

function RuleForm({
    today,
    rule,
    template,
}: {
    today: string;
    rule?: Rule;
    /** Werte der letzten Regel als Vorschlag */
    template?: Rule;
}) {
    const source = rule ?? template;
    const initial = {
        valid_from: rule?.valid_from ?? today,
        daily_target_minutes: source?.daily_target_minutes ?? null,
        undo_seconds: String(source?.undo_seconds ?? 120),
        max_backdate_days: String(source?.max_backdate_days ?? 7),
        steps: (source?.break_steps ?? []).map((s, key): StepRow => ({
            key,
            after: s.after_minutes,
            pause: String(s.break_minutes),
        })),
    };
    const [data, setData] = useState(initial);
    const update = (key: number, change: Partial<StepRow>): void =>
        setData({
            ...data,
            steps: data.steps.map((s) =>
                s.key === key ? { ...s, ...change } : s,
            ),
        });

    return (
        <FormDialog
            label={rule ? 'Ändern' : 'Neue Regel'}
            ariaLabel={
                rule
                    ? `Regel ab ${dateNumeric(rule.valid_from)} ändern`
                    : undefined
            }
            title={rule ? 'Regel ändern' : 'Neue Regel'}
            variant={rule ? 'ghost' : 'default'}
            size={rule ? 'sm' : 'default'}
            onOpen={() => setData(initial)}
            save={(action) => {
                const body = {
                    valid_from: data.valid_from,
                    daily_target_minutes: data.daily_target_minutes,
                    undo_seconds: Number(data.undo_seconds),
                    max_backdate_days: Number(data.max_backdate_days),
                    break_steps: data.steps
                        .map((s) => ({
                            after_minutes: s.after,
                            break_minutes: Number(s.pause),
                        }))
                        .sort(
                            (a, b) =>
                                (a.after_minutes ?? 0) - (b.after_minutes ?? 0),
                        ),
                };

                return rule
                    ? action.run('PUT', `org/working-time-rules/${rule.id}`, {
                          body,
                          etag: etagOf(rule),
                          done: 'Regel geändert',
                      })
                    : action.run('POST', 'org/working-time-rules', {
                          body,
                          done: 'Regel erfasst',
                      });
            }}
        >
            {({ errors }) => (
                <>
                    <Field label="Gültig ab" required error={errors.valid_from}>
                        <Input
                            type="date"
                            value={data.valid_from}
                            onChange={(e) =>
                                setData({ ...data, valid_from: e.target.value })
                            }
                        />
                    </Field>
                    <DurationField
                        label="Soll je Tag bei 100 Prozent"
                        required
                        error={errors.daily_target_minutes}
                        value={data.daily_target_minutes}
                        onChange={(minutes) =>
                            setData({ ...data, daily_target_minutes: minutes })
                        }
                    />
                    <fieldset className="flex flex-col gap-3">
                        <legend className="text-sm font-medium">
                            Gesetzliche Pause
                        </legend>
                        <p className="text-sm text-muted-foreground">
                            Nach dieser Arbeitszeit zählen die Minuten nicht als
                            Arbeit. Gestempelte Pausen werden angerechnet.
                        </p>
                        {data.steps.map((step, i) => (
                            <div
                                key={step.key}
                                className="grid grid-cols-[1fr_1fr_auto] items-end gap-2"
                            >
                                <DurationField
                                    label="Nach Arbeitszeit"
                                    hint="z. B. 5:00"
                                    error={
                                        errors[`break_steps.${i}.after_minutes`]
                                    }
                                    value={step.after}
                                    onChange={(after) =>
                                        update(step.key, { after })
                                    }
                                />
                                <Field
                                    label="Pause"
                                    hint="Minuten"
                                    error={
                                        errors[`break_steps.${i}.break_minutes`]
                                    }
                                >
                                    <Input
                                        type="number"
                                        min={1}
                                        max={240}
                                        value={step.pause}
                                        onChange={(e) =>
                                            update(step.key, {
                                                pause: e.target.value,
                                            })
                                        }
                                    />
                                </Field>
                                <Button
                                    variant="ghost"
                                    aria-label={`Stufe ${i + 1} entfernen`}
                                    onClick={() =>
                                        setData({
                                            ...data,
                                            steps: data.steps.filter(
                                                (s) => s.key !== step.key,
                                            ),
                                        })
                                    }
                                >
                                    Entfernen
                                </Button>
                            </div>
                        ))}
                        {data.steps.length < 5 ? (
                            <Button
                                variant="outline"
                                size="sm"
                                className="w-fit"
                                onClick={() =>
                                    setData({
                                        ...data,
                                        steps: [
                                            ...data.steps,
                                            {
                                                key:
                                                    Math.max(
                                                        -1,
                                                        ...data.steps.map(
                                                            (s) => s.key,
                                                        ),
                                                    ) + 1,
                                                after: null,
                                                pause: '30',
                                            },
                                        ],
                                    })
                                }
                            >
                                Stufe hinzufügen
                            </Button>
                        ) : null}
                    </fieldset>
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field
                            label="Rückgängig möglich"
                            hint="Sekunden nach der Buchung"
                            error={errors.undo_seconds}
                        >
                            <Input
                                type="number"
                                min={0}
                                max={3600}
                                value={data.undo_seconds}
                                onChange={(e) =>
                                    setData({
                                        ...data,
                                        undo_seconds: e.target.value,
                                    })
                                }
                            />
                        </Field>
                        <Field
                            label="Gehen nachtragen"
                            hint="Tage zurück, danach mit Antrag"
                            error={errors.max_backdate_days}
                        >
                            <Input
                                type="number"
                                min={0}
                                max={62}
                                value={data.max_backdate_days}
                                onChange={(e) =>
                                    setData({
                                        ...data,
                                        max_backdate_days: e.target.value,
                                    })
                                }
                            />
                        </Field>
                    </div>
                </>
            )}
        </FormDialog>
    );
}
