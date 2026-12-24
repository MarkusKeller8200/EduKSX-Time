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
    Textarea,
} from '@eduksx/ui';
import { useState } from 'react';
import {
    ConfirmButton,
    EmptyRow,
    Figures,
    FormDialog,
    Panel,
    Section,
    StatusBadge,
} from '@/components/kit';
import AppLayout from '@/layouts/app-layout';
import { days, period } from '@/time/format';
import { ABSENCE_STATUS, HALF_DAY } from '@/time/labels';
import type { Absence, AbsenceType, HalfDay, Vacation } from '@/time/types';

type Props = { absences: Absence[]; types: AbsenceType[]; vacation: Vacation };

/** Abwesenheiten und Ferienguthaben (TIM-F-09 bis F-11). */
export default function Absences({ absences, types, vacation }: Props) {
    return (
        <AppLayout
            title="Abwesenheiten und Ferien"
            lead="Ferien und weitere Arten mit Bewilligung gehen an Ihre vorgesetzte Person. Krankheit und ähnliche Arten gelten sofort."
            actions={<AbsenceForm types={types} />}
        >
            <Section title={`Ferien ${vacation.year}`}>
                {vacation.entitlement_days === null ? (
                    <p className="text-muted-foreground">
                        Für {vacation.year} ist noch kein Anspruch erfasst.
                        Bitte bei der Schulverwaltung melden.
                    </p>
                ) : (
                    <Figures
                        items={[
                            {
                                label: 'Anspruch',
                                value: days(
                                    vacation.entitlement_days +
                                        vacation.carried_over_days,
                                ),
                                hint:
                                    vacation.carried_over_days !== 0
                                        ? `davon ${days(vacation.carried_over_days)} Übertrag`
                                        : undefined,
                            },
                            {
                                label: 'Bezogen',
                                value: days(vacation.taken_days),
                            },
                            {
                                label: 'Geplant',
                                value: days(vacation.planned_days),
                                hint: 'bewilligt, noch nicht bezogen',
                            },
                            {
                                label: 'Rest',
                                value: days(vacation.remaining_days),
                            },
                        ]}
                    />
                )}
            </Section>
            <Section title="Meine Abwesenheiten">
                <Panel>
                    <Table scrollLabel="Meine Abwesenheiten">
                        <TableHeader>
                            <TableRow>
                                <TableHead>Zeit</TableHead>
                                <TableHead>Art</TableHead>
                                <TableHead>Status</TableHead>
                                <TableHead>
                                    <span className="sr-only">Aktion</span>
                                </TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {absences.length === 0 ? (
                                <EmptyRow columns={4}>
                                    Noch keine Abwesenheit erfasst.
                                </EmptyRow>
                            ) : (
                                absences.map((absence) => (
                                    <Row key={absence.id} absence={absence} />
                                ))
                            )}
                        </TableBody>
                    </Table>
                </Panel>
            </Section>
        </AppLayout>
    );
}

function Row({ absence }: { absence: Absence }) {
    const time = period(absence.valid_from, absence.valid_until);

    return (
        <TableRow>
            <TableCell className="whitespace-nowrap">
                {time}
                {absence.half_day ? (
                    <span className="block text-xs text-muted-foreground">
                        {HALF_DAY[absence.half_day]}
                    </span>
                ) : null}
            </TableCell>
            <TableCell>
                {absence.absence_type_name}
                {absence.remark ? (
                    <span className="block text-xs text-muted-foreground">
                        {absence.remark}
                    </span>
                ) : null}
            </TableCell>
            <TableCell>
                <StatusBadge status={ABSENCE_STATUS[absence.status]} />
                {absence.decision_note ? (
                    <span className="mt-1 block text-xs text-muted-foreground">
                        {absence.decision_note}
                    </span>
                ) : null}
            </TableCell>
            <TableCell className="text-right">
                {['requested', 'approved', 'recorded'].includes(
                    absence.status,
                ) ? (
                    <ConfirmButton
                        label="Zurückziehen"
                        ariaLabel={`${absence.absence_type_name} ${time} zurückziehen`}
                        title={`${absence.absence_type_name} zurückziehen?`}
                        description={`${time}. Die Tage zählen danach wieder als normale Arbeitstage.`}
                        confirmLabel="Zurückziehen"
                        run={(action) =>
                            action.run('DELETE', `me/absences/${absence.id}`, {
                                done: 'Abwesenheit zurückgezogen',
                            })
                        }
                    />
                ) : null}
            </TableCell>
        </TableRow>
    );
}

function AbsenceForm({ types }: { types: AbsenceType[] }) {
    const empty = {
        absence_type_id: '',
        valid_from: '',
        valid_until: '',
        half_day: '' as HalfDay | '',
        remark: '',
    };
    const [data, setData] = useState(empty);
    const type = types.find((t) => t.id === data.absence_type_id);
    const isOneDay =
        data.valid_from !== '' && data.valid_from === data.valid_until;

    return (
        <FormDialog
            label="Abwesenheit erfassen"
            title="Abwesenheit erfassen"
            size="default"
            submitLabel={type?.needs_approval ? 'Beantragen' : 'Erfassen'}
            onOpen={() => setData(empty)}
            save={(action) =>
                action.run('POST', 'me/absences', {
                    body: {
                        ...data,
                        valid_until: data.valid_until || data.valid_from,
                        half_day:
                            isOneDay && data.half_day ? data.half_day : null,
                        remark: type?.is_sensitive
                            ? null
                            : data.remark.trim() || null,
                    },
                    done: type?.needs_approval
                        ? 'Antrag gesendet'
                        : 'Abwesenheit erfasst',
                })
            }
        >
            {({ errors }) => (
                <>
                    <Field
                        label="Art"
                        required
                        error={errors.absence_type_id}
                        hint={
                            type?.needs_approval
                                ? 'Braucht eine Bewilligung.'
                                : type
                                  ? 'Gilt sofort.'
                                  : undefined
                        }
                    >
                        <NativeSelect
                            placeholder="Bitte wählen"
                            value={data.absence_type_id}
                            onChange={(e) =>
                                setData({
                                    ...data,
                                    absence_type_id: e.target.value,
                                })
                            }
                        >
                            {types.map((t) => (
                                <option key={t.id} value={t.id}>
                                    {t.name}
                                </option>
                            ))}
                        </NativeSelect>
                    </Field>
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field label="Von" required error={errors.valid_from}>
                            <Input
                                type="date"
                                value={data.valid_from}
                                onChange={(e) =>
                                    setData({
                                        ...data,
                                        valid_from: e.target.value,
                                        valid_until:
                                            data.valid_until < e.target.value
                                                ? e.target.value
                                                : data.valid_until,
                                    })
                                }
                            />
                        </Field>
                        <Field label="Bis" required error={errors.valid_until}>
                            <Input
                                type="date"
                                min={data.valid_from}
                                value={data.valid_until}
                                onChange={(e) =>
                                    setData({
                                        ...data,
                                        valid_until: e.target.value,
                                    })
                                }
                            />
                        </Field>
                    </div>
                    {isOneDay ? (
                        <Field label="Dauer" error={errors.half_day}>
                            <NativeSelect
                                value={data.half_day}
                                onChange={(e) =>
                                    setData({
                                        ...data,
                                        half_day: e.target.value as
                                            | HalfDay
                                            | '',
                                    })
                                }
                            >
                                <option value="">Ganzer Tag</option>
                                <option value="morning">Vormittag</option>
                                <option value="afternoon">Nachmittag</option>
                            </NativeSelect>
                        </Field>
                    ) : null}
                    {type?.is_sensitive ? (
                        <p className="text-sm text-muted-foreground">
                            Gründe oder eine Diagnose braucht es hier nicht.
                        </p>
                    ) : (
                        <Field
                            label="Bemerkung"
                            error={errors.remark}
                            hint="Freiwillig"
                        >
                            <Textarea
                                rows={2}
                                maxLength={300}
                                value={data.remark}
                                onChange={(e) =>
                                    setData({ ...data, remark: e.target.value })
                                }
                            />
                        </Field>
                    )}
                </>
            )}
        </FormDialog>
    );
}
