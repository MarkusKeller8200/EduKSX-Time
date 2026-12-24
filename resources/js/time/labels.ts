import type {
    AbsenceStatus,
    AnnualCategory,
    BookingKind,
    CorrectionStatus,
    HalfDay,
    MonthStatus,
} from './types.ts';

export const BOOKING_KIND: Record<BookingKind, string> = {
    clock_in: 'Kommen',
    break_start: 'Pause',
    break_end: 'Pause beendet',
    clock_out: 'Gehen',
};

export const HALF_DAY: Record<HalfDay, string> = {
    morning: 'Vormittag',
    afternoon: 'Nachmittag',
};

export const ANNUAL_CATEGORY: Record<AnnualCategory, string> = {
    teaching: 'Unterricht',
    school: 'Schule',
    collaboration: 'Zusammenarbeit',
    training: 'Weiterbildung',
};

type Variant = 'secondary' | 'success' | 'warning' | 'info' | 'destructive';
type StatusLabel = { text: string; variant: Variant };

export const ABSENCE_STATUS: Record<AbsenceStatus, StatusLabel> = {
    requested: { text: 'beantragt', variant: 'warning' },
    approved: { text: 'bewilligt', variant: 'success' },
    rejected: { text: 'abgelehnt', variant: 'destructive' },
    recorded: { text: 'erfasst', variant: 'info' },
    cancelled: { text: 'zurückgezogen', variant: 'secondary' },
};

export const CORRECTION_STATUS: Record<CorrectionStatus, StatusLabel> = {
    requested: { text: 'beantragt', variant: 'warning' },
    confirmed: { text: 'bestätigt', variant: 'success' },
    rejected: { text: 'abgelehnt', variant: 'destructive' },
    withdrawn: { text: 'zurückgezogen', variant: 'secondary' },
};

export const MONTH_STATUS: Record<MonthStatus, StatusLabel> = {
    open: { text: 'offen', variant: 'secondary' },
    submitted: { text: 'eingereicht', variant: 'warning' },
    approved: { text: 'visiert', variant: 'success' },
    returned: { text: 'zurückgegeben', variant: 'destructive' },
};
