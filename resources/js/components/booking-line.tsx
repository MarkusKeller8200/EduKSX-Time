import { clock } from '@/time/format';
import { BOOKING_KIND } from '@/time/labels';
import type { BookingType, ProposedBooking } from '@/time/types';

/** Buchungen eines Tags in einer Zeile: «07:30 Kommen, 12:00 Pause …» */
export default function BookingLine({
    bookings,
    types,
}: {
    bookings: ProposedBooking[];
    types: BookingType[];
}) {
    if (bookings.length === 0) {
        return <span className="text-muted-foreground">keine Buchung</span>;
    }
    const names = [...new Set(bookings.map((b) => b.booking_type_id))]
        .map((id) => types.find((t) => t.id === id)?.name)
        .filter(Boolean);

    return (
        <span>
            {bookings
                .map(
                    (b) =>
                        `${clock(b.booked_at)} ${BOOKING_KIND[b.booking_kind]}`,
                )
                .join(', ')}
            {names.length > 0 ? ` (${names.join(', ')})` : ''}
        </span>
    );
}
