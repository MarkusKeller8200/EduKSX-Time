import {
    Badge,
    buttonClasses,
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@eduksx/ui';
import { EmptyRow, Panel } from '@/components/kit';
import { balance, clock, dateOf, dateShort, duration } from '@/time/format';
import { HALF_DAY } from '@/time/labels';
import type { BookingType, Day } from '@/time/types';

/** Auf dem Handy bleiben Tag, Zeiten, Ist und Saldo; Pause und Soll stehen dort nicht. */
const WIDE = 'max-sm:hidden';

/** Tage mit Buchungen, Pause, Ist und Saldo; gleiche Darstellung in Verlauf, Monat und Team. */
export default function DayTable({
    days,
    types,
    caption,
    canCorrect = false,
}: {
    days: Day[];
    types: BookingType[];
    caption: string;
    /** Knopf «Korrigieren» je Tag */
    canCorrect?: boolean;
}) {
    return (
        <Panel>
            <Table scrollLabel={caption}>
                <caption className="sr-only">{caption}</caption>
                <TableHeader>
                    <TableRow>
                        <TableHead>Tag</TableHead>
                        <TableHead>Zeiten</TableHead>
                        <TableHead numeric className={WIDE}>
                            Pause
                        </TableHead>
                        <TableHead numeric className={WIDE}>
                            Soll
                        </TableHead>
                        <TableHead numeric>Ist</TableHead>
                        <TableHead numeric>Saldo</TableHead>
                        {canCorrect ? (
                            <TableHead>
                                <span className="sr-only">Aktion</span>
                            </TableHead>
                        ) : null}
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {days.length === 0 ? (
                        <EmptyRow columns={canCorrect ? 7 : 6}>
                            Keine Tage in dieser Zeit.
                        </EmptyRow>
                    ) : (
                        days.map((day) => (
                            <TableRow key={day.date}>
                                <TableHead
                                    scope="row"
                                    className="whitespace-nowrap"
                                >
                                    {dateShort(day.date)}
                                    {day.is_today ? (
                                        <span className="block text-xs font-normal text-muted-foreground">
                                            heute
                                        </span>
                                    ) : null}
                                </TableHead>
                                <TableCell className="sm:min-w-44">
                                    <Times day={day} types={types} />
                                </TableCell>
                                <TableCell numeric className={WIDE}>
                                    {day.stamped_break_minutes +
                                        day.legal_break_minutes >
                                    0
                                        ? duration(
                                              day.stamped_break_minutes +
                                                  day.legal_break_minutes,
                                          )
                                        : '–'}
                                    {day.legal_break_minutes > 0 ? (
                                        <span className="block text-xs text-muted-foreground">
                                            {duration(day.legal_break_minutes)}{' '}
                                            gesetzlich
                                        </span>
                                    ) : null}
                                </TableCell>
                                <TableCell numeric className={WIDE}>
                                    {duration(day.target_minutes)}
                                </TableCell>
                                <TableCell numeric>
                                    {isFuture(day)
                                        ? '–'
                                        : duration(
                                              day.actual_minutes +
                                                  day.absence_minutes,
                                          )}
                                </TableCell>
                                <TableCell numeric className="font-semibold">
                                    {isFuture(day)
                                        ? '–'
                                        : balance(day.balance_minutes)}
                                </TableCell>
                                {canCorrect ? (
                                    <TableCell className="text-right">
                                        {isFuture(day) ? null : (
                                            <a
                                                href={`/korrekturen?tag=${day.date}`}
                                                className={buttonClasses({
                                                    variant: 'ghost',
                                                    size: 'sm',
                                                })}
                                                aria-label={`${dateShort(day.date)} korrigieren`}
                                            >
                                                <span className="max-sm:hidden">
                                                    Korrigieren
                                                </span>
                                                <span
                                                    aria-hidden="true"
                                                    className="text-lg sm:hidden"
                                                >
                                                    ✎
                                                </span>
                                            </a>
                                        )}
                                    </TableCell>
                                ) : null}
                            </TableRow>
                        ))
                    )}
                </TableBody>
            </Table>
        </Panel>
    );
}

/** Künftige Tage haben ein Soll, aber noch kein Ist und keinen Saldo. */
function isFuture(day: Day): boolean {
    return day.date > dateOf(Date.now());
}

function Times({ day, types }: { day: Day; types: BookingType[] }) {
    const spans: string[] = [];
    let from: string | null = null;
    for (const booking of day.bookings) {
        if (
            booking.booking_kind === 'clock_in' ||
            booking.booking_kind === 'break_end'
        ) {
            from = booking.booked_at;
        } else if (from) {
            spans.push(`${clock(from)}–${clock(booking.booked_at)}`);
            from = null;
        }
    }
    if (from) {
        spans.push(`${clock(from)}–${day.is_today ? 'läuft' : 'offen'}`);
    }
    // Kennzeichen, damit eine nicht live erfasste Zeit beim Visieren auffällt (TIM-F-06, TIM-NF-03)
    const marks = [
        day.bookings.some((b) => b.origin === 'backdated') && 'nachgetragen',
        day.bookings.some((b) => b.is_offline && b.origin !== 'backdated') &&
            'später übertragen',
        day.bookings.some((b) => b.origin === 'correction') && 'korrigiert',
        day.bookings.some((b) => b.is_clock_deviant) &&
            'Uhr des Geräts wich ab',
    ].filter(Boolean);
    const used = [...new Set(day.bookings.map((b) => b.booking_type_id))]
        .map((id) => types.find((t) => t.id === id)?.name)
        .filter(Boolean);

    return (
        <div className="flex flex-col gap-1">
            {day.calendar_name ? <span>{day.calendar_name}</span> : null}
            {day.absences.map((absence) => (
                <span key={absence.id}>
                    {absence.name}
                    {absence.half_day ? ` (${HALF_DAY[absence.half_day]})` : ''}
                </span>
            ))}
            {spans.length > 0 ? (
                <span className="flex flex-wrap gap-x-2 tabular-nums">
                    {spans.map((span) => (
                        <span key={span} className="whitespace-nowrap">
                            {span}
                        </span>
                    ))}
                </span>
            ) : null}
            {used.length > 0 ? (
                <span className="text-xs text-muted-foreground">
                    {used.join(', ')}
                </span>
            ) : null}
            {marks.length > 0 ? (
                <span className="text-xs text-warning">{marks.join(', ')}</span>
            ) : null}
            {day.is_incomplete ? (
                <Badge variant="warning" className="w-fit">
                    ! Gehen fehlt
                </Badge>
            ) : null}
            {!spans.length &&
            !day.absences.length &&
            !day.calendar_name &&
            day.target_minutes > 0 &&
            !day.is_today &&
            !isFuture(day) ? (
                <span className="text-muted-foreground">Keine Buchung</span>
            ) : null}
        </div>
    );
}
