import { router } from '@inertiajs/react';
import { Alert, Checkbox } from '@eduksx/ui';
import { useState } from 'react';
import type { ReactNode } from 'react';
import MonthNav from '@/components/month-nav';
import DayTable from '@/components/day-table';
import { Figures, Section, StatusBadge } from '@/components/kit';
import { balance, dateShort, days, duration, monthName } from '@/time/format';
import { MONTH_STATUS } from '@/time/labels';
import type { BookingType, Month } from '@/time/types';

/** Monat mit Summen und Tagen, für die Person selbst und die vorgesetzte Person gleich (TIM-F-13). */
export default function MonthView({
    month,
    firstMonth,
    currentMonth,
    types,
    href,
    canCorrect,
    actions,
}: {
    month: Month;
    /** Frühere Monate sind nicht zugänglich */
    firstMonth?: string;
    currentMonth: string;
    types: BookingType[];
    /** Adresse ohne Monat, z. B. «/monat» */
    href: string;
    canCorrect?: boolean;
    /** Einreichen bzw. Visieren */
    actions?: ReactNode;
}) {
    const [isShort, setIsShort] = useState(true);
    const { closing } = month;
    const list = month.days.filter(
        (day) =>
            !isShort ||
            day.target_minutes > 0 ||
            day.bookings.length > 0 ||
            day.absences.length > 0,
    );

    return (
        <>
            <MonthNav
                month={month.month}
                first={firstMonth}
                last={currentMonth}
                onChange={(next) => router.visit(`${href}/${next}`)}
            >
                <StatusBadge status={MONTH_STATUS[month.status]} />
                {actions ? (
                    <div className="ml-auto flex flex-wrap gap-2">
                        {actions}
                    </div>
                ) : null}
            </MonthNav>
            {closing?.status === 'returned' ? (
                <Alert variant="warning" title="Der Monat ist zurückgegeben">
                    {closing.decision_note}
                </Alert>
            ) : null}
            {month.incomplete_days.length > 0 ? (
                <Alert variant="warning" title="Unvollständige Tage">
                    Es fehlt eine Buchung am{' '}
                    {month.incomplete_days.map(dateShort).join(', ')}. Bitte
                    zuerst korrigieren.
                </Alert>
            ) : null}
            <Figures
                items={[
                    {
                        label: 'Ist',
                        value: duration(
                            month.actual_minutes + month.absence_minutes,
                        ),
                        hint:
                            month.absence_minutes > 0
                                ? `davon ${duration(month.absence_minutes)} Abwesenheit`
                                : undefined,
                    },
                    { label: 'Soll', value: duration(month.target_minutes) },
                    {
                        label: 'Saldo im Monat',
                        value: balance(month.balance_minutes),
                        hint:
                            month.adjustment_minutes !== 0
                                ? `dazu ${balance(month.adjustment_minutes)} Ausgleich`
                                : undefined,
                    },
                    {
                        label: 'Zeitsaldo gesamt',
                        value: balance(month.total_minutes),
                        hint: `Übertrag ${balance(month.carried_minutes)}`,
                    },
                ]}
            />
            {month.vacation.entitlement_days !== null ? (
                <p className="text-sm text-muted-foreground">
                    Ferien {month.vacation.year}:{' '}
                    {days(month.vacation.taken_days)} bezogen,{' '}
                    {days(month.vacation.remaining_days)} Rest.
                </p>
            ) : null}
            <Section
                title="Tage"
                action={
                    <Checkbox
                        label="Nur Arbeitstage"
                        checked={isShort}
                        onChange={(e) => setIsShort(e.target.checked)}
                    />
                }
            >
                <DayTable
                    days={list}
                    types={types}
                    caption={`Tage im ${monthName(month.month)}`}
                    canCorrect={
                        canCorrect &&
                        month.status !== 'approved' &&
                        month.status !== 'submitted'
                    }
                />
            </Section>
        </>
    );
}
