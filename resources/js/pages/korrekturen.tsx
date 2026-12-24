import { router } from '@inertiajs/react';
import {
    Alert,
    Button,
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
import type { FormEvent } from 'react';
import { ActionError, useAction } from '@/components/action-provider';
import BookingLine from '@/components/booking-line';
import {
    ConfirmButton,
    EmptyRow,
    Panel,
    Section,
    StatusBadge,
} from '@/components/kit';
import AppLayout from '@/layouts/app-layout';
import {
    addDays,
    clock,
    dateLong,
    dateNumeric,
    dateOf,
    instantOf,
    isoSeconds,
} from '@/time/format';
import { BOOKING_KIND, CORRECTION_STATUS } from '@/time/labels';
import type { BookingKind, BookingType, Correction, Day } from '@/time/types';

type Props = {
    date: string;
    today: string;
    day: Day;
    corrections: Correction[];
    bookingTypes: BookingType[];
};

/**
 * Korrektur beantragen (TIM-F-12): Die Person beschreibt den Tag, wie er war. Er gilt erst nach der Bestätigung; die
 * bisherigen Buchungen bleiben im Verlauf erhalten.
 */
export default function Corrections(props: Props) {
    const { date, today, corrections, bookingTypes } = props;

    return (
        <AppLayout
            title="Korrekturen"
            lead="Etwas vergessen oder falsch gestempelt? Beschreiben Sie den Tag, wie er war. Ihre vorgesetzte Person bestätigt die Änderung."
        >
            <Section title="Tag korrigieren">
                <div className="max-w-56">
                    <Field label="Tag">
                        <Input
                            type="date"
                            max={today}
                            value={date}
                            onChange={(e) => {
                                if (e.target.value) {
                                    router.get(
                                        '/korrekturen',
                                        { tag: e.target.value },
                                        { preserveScroll: true },
                                    );
                                }
                            }}
                        />
                    </Field>
                </div>
                {/* neuer Tag, neues Formular */}
                <CorrectionForm key={date} {...props} />
            </Section>
            <Section title="Meine Anträge">
                <Panel>
                    <Table scrollLabel="Meine Anträge">
                        <TableHeader>
                            <TableRow>
                                <TableHead>Tag</TableHead>
                                <TableHead>Beantragt</TableHead>
                                <TableHead>Status</TableHead>
                                <TableHead>
                                    <span className="sr-only">Aktion</span>
                                </TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {corrections.length === 0 ? (
                                <EmptyRow columns={4}>
                                    Noch kein Antrag.
                                </EmptyRow>
                            ) : (
                                corrections.map((correction) => (
                                    <TableRow key={correction.id}>
                                        <TableCell className="whitespace-nowrap">
                                            {dateNumeric(correction.work_on)}
                                        </TableCell>
                                        <TableCell>
                                            <BookingLine
                                                bookings={
                                                    correction.proposed_bookings
                                                }
                                                types={bookingTypes}
                                            />
                                            <span className="block text-xs text-muted-foreground">
                                                {correction.reason}
                                            </span>
                                        </TableCell>
                                        <TableCell>
                                            <StatusBadge
                                                status={
                                                    CORRECTION_STATUS[
                                                        correction.status
                                                    ]
                                                }
                                            />
                                            {correction.decision_note ? (
                                                <span className="mt-1 block text-xs text-muted-foreground">
                                                    {correction.decision_note}
                                                </span>
                                            ) : null}
                                        </TableCell>
                                        <TableCell className="text-right">
                                            {correction.status ===
                                            'requested' ? (
                                                <ConfirmButton
                                                    label="Zurückziehen"
                                                    ariaLabel={`Antrag für ${dateNumeric(correction.work_on)} zurückziehen`}
                                                    title="Antrag zurückziehen?"
                                                    confirmLabel="Zurückziehen"
                                                    run={(action) =>
                                                        action.run(
                                                            'DELETE',
                                                            `me/booking-corrections/${correction.id}`,
                                                            {
                                                                done: 'Antrag zurückgezogen',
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
        </AppLayout>
    );
}

type Row = {
    key: number;
    kind: BookingKind;
    time: string;
    typeId: string;
    isNextDay: boolean;
};

function CorrectionForm({ date, day, corrections, bookingTypes }: Props) {
    const active = bookingTypes.filter(
        (type) =>
            type.is_active ||
            day.bookings.some((b) => b.booking_type_id === type.id),
    );
    const [rows, setRows] = useState<Row[]>(() =>
        day.bookings.map((booking, key) => ({
            key,
            kind: booking.booking_kind,
            time: clock(booking.booked_at),
            typeId: booking.booking_type_id,
            isNextDay: dateOf(booking.booked_at) !== date,
        })),
    );
    const [reason, setReason] = useState('');
    const [problem, setProblem] = useState('');
    const action = useAction();
    const update = (key: number, change: Partial<Row>): void =>
        setRows(
            rows.map((row) => (row.key === key ? { ...row, ...change } : row)),
        );
    const add = (): void => {
        const last = rows.at(-1);
        setRows([
            ...rows,
            {
                key: Math.max(-1, ...rows.map((r) => r.key)) + 1,
                kind:
                    !last || last.kind === 'clock_out'
                        ? 'clock_in'
                        : last.kind === 'break_start'
                          ? 'break_end'
                          : 'clock_out',
                time: '',
                typeId: last?.typeId ?? active[0]?.id ?? '',
                isNextDay: last?.isNextDay ?? false,
            },
        ]);
    };
    const open = corrections.find(
        (c) => c.work_on === date && c.status === 'requested',
    );
    if (open) {
        return (
            <Alert variant="info">
                Für diesen Tag wartet bereits ein Antrag. Ziehen Sie ihn unten
                zurück, um etwas anderes zu beantragen.
            </Alert>
        );
    }

    const submit = async (event: FormEvent): Promise<void> => {
        event.preventDefault();
        if (rows.some((row) => row.time === '')) {
            setProblem('Bitte bei jeder Zeile eine Zeit eintragen.');

            return;
        }
        setProblem('');
        const saved = await action.run('POST', 'me/booking-corrections', {
            body: {
                work_on: date,
                reason,
                proposed_bookings: rows
                    .map((row) => ({
                        booking_kind: row.kind,
                        booked_at: isoSeconds(
                            instantOf(
                                row.isNextDay ? addDays(date, 1) : date,
                                row.time,
                            ),
                        ),
                        booking_type_id: row.typeId,
                    }))
                    .sort((a, b) => a.booked_at.localeCompare(b.booked_at)),
            },
            done: 'Antrag gesendet',
        });
        if (saved) {
            setReason('');
        }
    };

    return (
        <form
            onSubmit={(event) => void submit(event)}
            className="flex max-w-3xl flex-col gap-4"
            noValidate
        >
            <fieldset className="flex flex-col gap-3">
                <legend className="mb-2 font-medium">
                    Buchungen am {dateLong(date)}
                </legend>
                {rows.length === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        Keine Buchung. Fügen Sie die fehlenden hinzu, oder
                        beantragen Sie den Tag so (ohne Arbeitszeit).
                    </p>
                ) : null}
                {rows.map((row, i) => (
                    <div
                        key={row.key}
                        role="group"
                        aria-label={`Buchung ${i + 1}`}
                        className="grid grid-cols-2 items-end gap-2 rounded-lg border border-border bg-card p-3 sm:grid-cols-[1fr_7rem_1fr_auto]"
                    >
                        <Field label="Buchung">
                            <NativeSelect
                                value={row.kind}
                                onChange={(e) =>
                                    update(row.key, {
                                        kind: e.target.value as BookingKind,
                                    })
                                }
                            >
                                {Object.entries(BOOKING_KIND).map(
                                    ([kind, label]) => (
                                        <option key={kind} value={kind}>
                                            {label}
                                        </option>
                                    ),
                                )}
                            </NativeSelect>
                        </Field>
                        <Field label="Zeit">
                            <Input
                                type="time"
                                value={row.time}
                                onChange={(e) =>
                                    update(row.key, { time: e.target.value })
                                }
                            />
                        </Field>
                        <Field label="Art">
                            <NativeSelect
                                value={row.typeId}
                                onChange={(e) =>
                                    update(row.key, { typeId: e.target.value })
                                }
                            >
                                {active.map((type) => (
                                    <option key={type.id} value={type.id}>
                                        {type.name}
                                    </option>
                                ))}
                            </NativeSelect>
                        </Field>
                        <Button
                            variant="ghost"
                            aria-label={`Buchung ${i + 1} entfernen`}
                            onClick={() =>
                                setRows(rows.filter((r) => r.key !== row.key))
                            }
                        >
                            Entfernen
                        </Button>
                        <label className="col-span-full flex items-center gap-2 text-sm text-muted-foreground">
                            <input
                                type="checkbox"
                                className="size-4"
                                checked={row.isNextDay}
                                onChange={(e) =>
                                    update(row.key, {
                                        isNextDay: e.target.checked,
                                    })
                                }
                            />
                            nach Mitternacht
                        </label>
                    </div>
                ))}
                <Button variant="outline" className="w-fit" onClick={add}>
                    Buchung hinzufügen
                </Button>
            </fieldset>
            <Field
                label="Begründung"
                required
                hint="Kurz, z. B. «Gehen vergessen». Keine Angaben zur Gesundheit."
                error={action.errors.reason}
            >
                <Textarea
                    rows={2}
                    maxLength={500}
                    value={reason}
                    onChange={(e) => setReason(e.target.value)}
                />
            </Field>
            {problem ? (
                <Alert variant="destructive" announce>
                    {problem}
                </Alert>
            ) : (
                <ActionError action={action} />
            )}
            <Button type="submit" className="w-fit" loading={action.isBusy}>
                Korrektur beantragen
            </Button>
        </form>
    );
}
