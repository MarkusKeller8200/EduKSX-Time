import MonthView from '@/components/month-view';
import AppLayout from '@/layouts/app-layout';
import type { BookingType, Month } from '@/time/types';

type Props = {
    member: { id: string; name: string };
    month: Month;
    currentMonth: string;
    bookingTypes: BookingType[];
};

/** Monat eines Teammitglieds, nur zum Lesen; der Entscheid fällt unter «Mein Team». */
export default function TeamMonth({
    member,
    month,
    currentMonth,
    bookingTypes,
}: Props) {
    return (
        <AppLayout
            title={member.name}
            back={{ href: '/team', label: 'Mein Team' }}
        >
            <MonthView
                month={month}
                currentMonth={currentMonth}
                types={bookingTypes}
                href={`/team/${member.id}`}
            />
        </AppLayout>
    );
}
