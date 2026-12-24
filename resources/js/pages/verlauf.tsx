import { buttonClasses } from '@eduksx/ui';
import DayTable from '@/components/day-table';
import { Figures, Section } from '@/components/kit';
import AppLayout from '@/layouts/app-layout';
import { balance, duration } from '@/time/format';
import type { BookingType, Day, Schedule } from '@/time/types';

type Props = {
    history: {
        week: {
            actual_minutes: number;
            target_minutes: number;
            balance_minutes: number;
        };
        balance_until_yesterday_minutes: number;
        schedule: Schedule | null;
        days: Day[];
    };
    bookingTypes: BookingType[];
};

/** Letzte zwei Wochen und Zeitsaldo (TIM-F-08). */
export default function History({ history, bookingTypes }: Props) {
    const { week, schedule } = history;

    return (
        <AppLayout
            title="Verlauf"
            lead={
                schedule
                    ? `Pensum ${schedule.workload_percent} %${schedule.job_title ? `, ${schedule.job_title}` : ''}. Der Saldo zählt bis gestern Abend, der laufende Tag kommt dazu.`
                    : 'Für Sie ist noch kein Arbeitsmodell hinterlegt, darum gibt es kein Soll. Bitte bei der Schulverwaltung melden.'
            }
            actions={
                <a href="/stempeln" className={buttonClasses({})}>
                    Stempeln
                </a>
            }
        >
            <Figures
                items={[
                    {
                        label: 'Zeitsaldo',
                        value: balance(history.balance_until_yesterday_minutes),
                        hint: 'bis gestern',
                    },
                    {
                        label: 'Ist diese Woche',
                        value: duration(week.actual_minutes),
                        hint: 'mit Abwesenheiten',
                    },
                    {
                        label: 'Soll diese Woche',
                        value: duration(week.target_minutes),
                        hint: 'bis heute',
                    },
                    {
                        label: 'Saldo diese Woche',
                        value: balance(week.balance_minutes),
                    },
                ]}
            />
            <Section title="Letzte 14 Tage">
                <DayTable
                    days={history.days.filter(
                        (day) =>
                            day.target_minutes > 0 ||
                            day.bookings.length > 0 ||
                            day.absences.length > 0 ||
                            day.calendar_name,
                    )}
                    types={bookingTypes}
                    caption="Tage mit Zeiten, Pause, Soll, Ist und Saldo"
                    canCorrect
                />
            </Section>
        </AppLayout>
    );
}
