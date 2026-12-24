import { router } from '@inertiajs/react';
import {
    buttonClasses,
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@eduksx/ui';
import MonthNav from '@/components/month-nav';
import { Panel, StatusBadge } from '@/components/kit';
import AppLayout from '@/layouts/app-layout';
import { balance, duration, monthName } from '@/time/format';
import { MONTH_STATUS } from '@/time/labels';
import type { Closing, MonthStatus } from '@/time/types';

type Props = {
    month: string;
    currentMonth: string;
    rows: {
        id: string;
        name: string;
        status: MonthStatus;
        closing: Closing | null;
    }[];
};

/** Stand der Monatsabschlüsse mit Summen, ohne einzelne Tage (Datenminimierung), und Export (TIM-F-15). */
export default function Months({ month, currentMonth, rows }: Props) {
    const open = rows.filter((row) => row.status !== 'approved').length;
    const go = (to: string): void =>
        router.get('/verwaltung/monate', { monat: to });

    return (
        <AppLayout
            title="Monatsabschlüsse"
            lead="Summen je Person. Einzelne Tage sieht nur die vorgesetzte Person."
            actions={
                <a
                    href={`/verwaltung/monate/${month}/export`}
                    download
                    className={buttonClasses({ variant: 'outline' })}
                >
                    Als CSV herunterladen
                </a>
            }
        >
            <MonthNav month={month} last={currentMonth} onChange={go}>
                <p className="text-sm text-muted-foreground">
                    {open === 0
                        ? 'Alle Monate sind visiert.'
                        : `${rows.length - open} von ${rows.length} visiert`}
                </p>
            </MonthNav>
            <Panel>
                <Table scrollLabel={`Monatsabschlüsse ${monthName(month)}`}>
                    <TableHeader>
                        <TableRow>
                            <TableHead>Name</TableHead>
                            <TableHead>Status</TableHead>
                            <TableHead numeric>Soll</TableHead>
                            <TableHead numeric>Ist</TableHead>
                            <TableHead numeric>Zeitsaldo</TableHead>
                            <TableHead numeric>Ferien Rest</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {rows.map(({ id, name, status, closing }) => (
                            <TableRow key={id}>
                                <TableCell>{name}</TableCell>
                                <TableCell>
                                    <StatusBadge
                                        status={MONTH_STATUS[status]}
                                    />
                                </TableCell>
                                <TableCell numeric>
                                    {closing
                                        ? duration(closing.target_minutes)
                                        : '–'}
                                </TableCell>
                                <TableCell numeric>
                                    {closing
                                        ? duration(
                                              closing.actual_minutes +
                                                  closing.absence_minutes,
                                          )
                                        : '–'}
                                </TableCell>
                                <TableCell numeric>
                                    {closing
                                        ? balance(closing.total_minutes)
                                        : '–'}
                                </TableCell>
                                <TableCell numeric>
                                    {closing
                                        ? closing.vacation_remaining_days
                                        : '–'}
                                </TableCell>
                            </TableRow>
                        ))}
                    </TableBody>
                </Table>
            </Panel>
        </AppLayout>
    );
}
