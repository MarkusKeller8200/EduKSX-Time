import { Link } from '@inertiajs/react';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@eduksx/ui';
import { ConfirmButton, Panel, Section, StatusBadge } from '@/components/kit';
import MonthView from '@/components/month-view';
import AppLayout from '@/layouts/app-layout';
import { balance, monthName } from '@/time/format';
import { MONTH_STATUS } from '@/time/labels';
import type { BookingType, Closing, Month } from '@/time/types';

type Props = {
    month: Month;
    currentMonth: string;
    closings: Closing[];
    bookingTypes: BookingType[];
};

/** Eigener Monat und Einreichen fürs Visum (TIM-F-13, F-14). */
export default function MonthPage({
    month,
    currentMonth,
    closings,
    bookingTypes,
}: Props) {
    const canSubmit =
        (month.status === 'open' || month.status === 'returned') &&
        month.month < currentMonth &&
        month.incomplete_days.length === 0;

    return (
        <AppLayout
            title="Monat"
            lead="Nach Monatsende reichen Sie den Monat ein. Danach lässt er sich nur noch ändern, wenn Ihre vorgesetzte Person ihn zurückgibt."
        >
            <MonthView
                month={month}
                currentMonth={currentMonth}
                types={bookingTypes}
                href="/monat"
                canCorrect
                actions={
                    canSubmit ? (
                        <ConfirmButton
                            label="Monat einreichen"
                            title={`${monthName(month.month)} einreichen?`}
                            description={`Zeitsaldo ${balance(month.total_minutes)}. Danach sind die Buchungen dieses Monats gesperrt.`}
                            confirmLabel="Einreichen"
                            tone="default"
                            variant="default"
                            size="default"
                            run={(action) =>
                                action.run(
                                    'POST',
                                    `me/month-closings/${month.month}/submission`,
                                    { done: 'Monat eingereicht' },
                                )
                            }
                        />
                    ) : null
                }
            />
            {closings.length > 0 ? (
                <Section title="Eingereichte Monate">
                    <Panel>
                        <Table scrollLabel="Eingereichte Monate">
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Monat</TableHead>
                                    <TableHead>Status</TableHead>
                                    <TableHead numeric>Zeitsaldo</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {closings.map((closing) => (
                                    <TableRow key={closing.id}>
                                        <TableCell>
                                            <Link
                                                href={`/monat/${closing.month}`}
                                                className="underline underline-offset-4"
                                            >
                                                {monthName(closing.month)}
                                            </Link>
                                        </TableCell>
                                        <TableCell>
                                            <StatusBadge
                                                status={
                                                    MONTH_STATUS[closing.status]
                                                }
                                            />
                                        </TableCell>
                                        <TableCell numeric>
                                            {balance(closing.total_minutes)}
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </Panel>
                </Section>
            ) : null}
        </AppLayout>
    );
}
