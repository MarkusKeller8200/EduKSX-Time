import { Link } from '@inertiajs/react';
import {
    Button,
    EmptyState,
    Field,
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
    Textarea,
} from '@eduksx/ui';
import { useState } from 'react';
import BookingLine from '@/components/booking-line';
import { FormDialog, Panel, Section } from '@/components/kit';
import AppLayout from '@/layouts/app-layout';
import {
    balance,
    dateLong,
    dateShort,
    duration,
    monthName,
    period,
    weekday,
} from '@/time/format';
import { useAction } from '@/components/action-provider';
import { etagOf } from '@/lib/api';
import { HALF_DAY } from '@/time/labels';
import type {
    Absence,
    Booking,
    Closing,
    Correction,
    HalfDay,
} from '@/time/types';

type Named = { user: { id: string; name: string } };
type Props = {
    days: string[];
    members: {
        id: string;
        name: string;
        absences: {
            valid_from: string;
            valid_until: string;
            half_day: HalfDay | null;
        }[];
    }[];
    openAbsences: (Absence & Named)[];
    openCorrections: (Correction & Named & { current: Booking[] })[];
    openClosings: (Closing & Named)[];
};

/** Team der vorgesetzten Person: offene Entscheide zuerst, dann wer in den nächsten zwei Wochen fehlt (TIM-F-14). */
export default function Team({
    days,
    members,
    openAbsences,
    openCorrections,
    openClosings,
}: Props) {
    const open =
        openAbsences.length + openCorrections.length + openClosings.length;

    return (
        <AppLayout
            title="Mein Team"
            lead="Sie sehen nur Personen, die Ihnen zugeteilt sind. Jede Einsicht in einen Monat steht im Sicherheitsprotokoll."
        >
            <Section title={open > 0 ? `Offen (${open})` : 'Offen'}>
                {open === 0 ? (
                    <EmptyState
                        title="Alles erledigt"
                        description="Es wartet kein Entscheid auf Sie."
                    />
                ) : (
                    <ul className="flex flex-col gap-3">
                        {openAbsences.map((absence) => (
                            <Item
                                key={absence.id}
                                name={absence.user.name}
                                title={`${absence.absence_type_name}, ${period(absence.valid_from, absence.valid_until)}${absence.half_day ? ` (${HALF_DAY[absence.half_day]})` : ''}`}
                                detail={absence.remark}
                                path={`org/team/absences/${absence.id}/decision`}
                                approveLabel="Bewilligen"
                                rejectLabel="Ablehnen"
                                version={absence}
                            />
                        ))}
                        {openCorrections.map((correction) => (
                            <Item
                                key={correction.id}
                                name={correction.user.name}
                                title={`Korrektur für ${dateLong(correction.work_on)}`}
                                detail={
                                    <>
                                        <span className="block">
                                            Bisher:{' '}
                                            <BookingLine
                                                bookings={correction.current}
                                                types={[]}
                                            />
                                        </span>
                                        <span className="block">
                                            Neu:{' '}
                                            <BookingLine
                                                bookings={
                                                    correction.proposed_bookings
                                                }
                                                types={[]}
                                            />
                                        </span>
                                        <span className="block">
                                            Begründung: {correction.reason}
                                        </span>
                                    </>
                                }
                                path={`org/team/booking-corrections/${correction.id}/decision`}
                                approveLabel="Bestätigen"
                                rejectLabel="Ablehnen"
                                version={correction}
                            />
                        ))}
                        {openClosings.map((closing) => (
                            <Item
                                key={closing.id}
                                name={closing.user.name}
                                title={`Monat ${monthName(closing.month)}`}
                                detail={
                                    <>
                                        Ist{' '}
                                        {duration(
                                            closing.actual_minutes +
                                                closing.absence_minutes,
                                        )}
                                        , Soll{' '}
                                        {duration(closing.target_minutes)},
                                        Zeitsaldo{' '}
                                        {balance(closing.total_minutes)}.{' '}
                                        <Link
                                            href={`/team/${closing.user.id}/${closing.month}`}
                                            className="underline underline-offset-4"
                                        >
                                            Tage ansehen
                                        </Link>
                                    </>
                                }
                                path={`org/team/month-closings/${closing.id}`}
                                isMonth
                                approveLabel="Visieren"
                                rejectLabel="Zurückgeben"
                                version={closing}
                            />
                        ))}
                    </ul>
                )}
            </Section>
            <Section
                title="Nächste zwei Wochen"
                description="Bewilligte und erfasste Abwesenheiten, ohne Angabe der Art."
            >
                <Panel>
                    <Table scrollLabel="Abwesenheiten der nächsten zwei Wochen">
                        <TableHeader>
                            <TableRow>
                                <TableHead>Person</TableHead>
                                {days.map((day) => (
                                    <TableHead
                                        key={day}
                                        className={`px-1.5 text-center text-xs whitespace-nowrap ${weekday(day) > 5 ? 'text-muted-foreground' : ''}`}
                                    >
                                        {dateShort(day)}
                                    </TableHead>
                                ))}
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {members.map((member) => (
                                <TableRow key={member.id}>
                                    <TableHead
                                        scope="row"
                                        className="whitespace-nowrap"
                                    >
                                        <Link
                                            href={`/team/${member.id}`}
                                            className="underline underline-offset-4"
                                        >
                                            {member.name}
                                        </Link>
                                    </TableHead>
                                    {days.map((day) => {
                                        const absence = member.absences.find(
                                            (a) =>
                                                a.valid_from <= day &&
                                                a.valid_until >= day,
                                        );

                                        return (
                                            <TableCell
                                                key={day}
                                                className={`px-1.5 text-center ${absence ? 'bg-info-soft text-info' : ''}`}
                                            >
                                                {absence ? (
                                                    <>
                                                        <span aria-hidden="true">
                                                            {absence.half_day
                                                                ? '½'
                                                                : '●'}
                                                        </span>
                                                        <span className="sr-only">
                                                            abwesend
                                                            {absence.half_day
                                                                ? `, ${HALF_DAY[absence.half_day]}`
                                                                : ''}
                                                        </span>
                                                    </>
                                                ) : null}
                                            </TableCell>
                                        );
                                    })}
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                </Panel>
            </Section>
        </AppLayout>
    );
}

function Item({
    name,
    title,
    detail,
    path,
    isMonth = false,
    approveLabel,
    rejectLabel,
    version,
}: {
    name: string;
    title: string;
    detail: React.ReactNode;
    path: string;
    /** Monate haben eigene Wege für Visum und Rückgabe */
    isMonth?: boolean;
    approveLabel: string;
    rejectLabel: string;
    version: { id: string; lock_version: number };
}) {
    const [note, setNote] = useState('');
    const approve = useAction();
    const etag = etagOf(version);

    return (
        <li className="flex flex-wrap items-center gap-3 rounded-lg border border-border bg-card p-4">
            <div className="min-w-60 flex-1">
                <p className="font-semibold">{name}</p>
                <p>{title}</p>
                {detail ? (
                    <div className="text-sm text-muted-foreground">
                        {detail}
                    </div>
                ) : null}
                {approve.error ? (
                    <p role="alert" className="mt-1 text-sm text-destructive">
                        {approve.error}
                    </p>
                ) : null}
            </div>
            <div className="flex gap-2">
                <Button
                    loading={approve.isBusy}
                    aria-label={`${approveLabel}: ${name}, ${title}`}
                    onClick={() =>
                        void approve.run(
                            'POST',
                            isMonth ? `${path}/approval` : path,
                            {
                                body: isMonth ? undefined : { approve: true },
                                etag,
                                done: isMonth ? 'Monat visiert' : 'Erledigt',
                            },
                        )
                    }
                >
                    {approveLabel}
                </Button>
                <FormDialog
                    label={rejectLabel}
                    ariaLabel={`${rejectLabel}: ${name}, ${title}`}
                    title={`${rejectLabel}: ${name}`}
                    description={title}
                    variant="outline"
                    size="default"
                    submitLabel={rejectLabel}
                    onOpen={() => setNote('')}
                    save={(action) =>
                        action.run('POST', isMonth ? `${path}/return` : path, {
                            body: isMonth ? { note } : { approve: false, note },
                            etag,
                            done: isMonth
                                ? 'Monat zurückgegeben'
                                : 'Antrag abgelehnt',
                        })
                    }
                >
                    {({ errors }) => (
                        <Field
                            label="Begründung"
                            required
                            error={errors.note}
                            hint={`${name} liest diesen Text.`}
                        >
                            <Textarea
                                rows={3}
                                maxLength={500}
                                value={note}
                                onChange={(e) => setNote(e.target.value)}
                            />
                        </Field>
                    )}
                </FormDialog>
            </div>
        </li>
    );
}
