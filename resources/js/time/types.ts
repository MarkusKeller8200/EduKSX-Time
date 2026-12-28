/** Formen der API (openapi/time-v1.json); Zeitpunkte ISO 8601 in UTC, Dauer in Minuten. */
export type BookingKind =
    | 'clock_in'
    | 'break_start'
    | 'break_end'
    | 'clock_out';
export type ClockState = 'out' | 'in' | 'break' | 'forgotten';
export type HalfDay = 'morning' | 'afternoon';
export type SegmentType = 'work' | 'break' | 'legal_break';

export type BreakStep = { after_minutes: number; break_minutes: number };

export type Booking = {
    id: string;
    booking_kind: BookingKind;
    booked_at: string;
    work_on: string;
    booking_type_id: string;
    origin: string;
    is_offline: boolean;
    is_clock_deviant: boolean;
    cancelled_at: string | null;
};

export type BookingType = {
    id: string;
    type_key: string;
    name: string;
    symbol: string;
    sort_order: number;
    is_active: boolean;
    lock_version: number;
};

export type Workplace = {
    id: string;
    name: string;
    latitude: number;
    longitude: number;
    radius_meters: number;
    is_active: boolean;
    lock_version: number;
};

export type Rule = {
    id: string;
    valid_from: string;
    daily_target_minutes: number;
    break_steps: BreakStep[];
    undo_seconds: number;
    max_backdate_days: number;
    lock_version: number;
};

export type Day = {
    date: string;
    is_today: boolean;
    is_incomplete: boolean;
    calendar_name: string | null;
    bookings: Booking[];
    absences: { id: string; name: string; half_day: HalfDay | null }[];
    segments: { type: SegmentType; from: string; until: string }[];
    target_minutes: number;
    actual_minutes: number;
    present_minutes: number;
    stamped_break_minutes: number;
    legal_break_minutes: number;
    absence_minutes: number;
    balance_minutes: number;
};

export type Status = {
    account_key: string;
    via_device: boolean;
    is_device_connected: boolean;
    /** Fehlt im Stand einer älteren Version auf dem Gerät. */
    is_push_available?: boolean;
    server_time: string;
    state: ClockState;
    last_booking: Booking | null;
    undo_until: string | null;
    target_reached_at: string | null;
    today: Day;
    rule: Rule;
    booking_types: BookingType[];
    /** fehlt in einem Stand, den eine ältere Version gespeichert hat */
    workplaces?: Workplace[];
    forgotten_since: string | null;
};

export type Vacation = {
    year: number;
    entitlement_days: number | null;
    carried_over_days: number;
    taken_days: number;
    planned_days: number;
    remaining_days: number;
};

export type AbsenceType = {
    id: string;
    type_key: string;
    name: string;
    counts_as_target: boolean;
    reduces_vacation: boolean;
    needs_approval: boolean;
    is_sensitive: boolean;
    sort_order: number;
    is_active: boolean;
    lock_version: number;
};

export type AbsenceStatus =
    | 'requested'
    | 'approved'
    | 'rejected'
    | 'recorded'
    | 'cancelled';

export type Absence = {
    id: string;
    absence_type_id: string;
    absence_type_name: string;
    valid_from: string;
    valid_until: string;
    half_day: HalfDay | null;
    status: AbsenceStatus;
    remark: string | null;
    decided_at: string | null;
    decision_note: string | null;
    lock_version: number;
};

export type ProposedBooking = {
    booking_kind: BookingKind;
    booked_at: string;
    booking_type_id: string;
};

export type CorrectionStatus =
    | 'requested'
    | 'confirmed'
    | 'rejected'
    | 'withdrawn';

export type Correction = {
    id: string;
    work_on: string;
    proposed_bookings: ProposedBooking[];
    reason: string;
    status: CorrectionStatus;
    decided_at: string | null;
    decision_note: string | null;
    lock_version: number;
};

export type MonthStatus = 'open' | 'submitted' | 'approved' | 'returned';

export type Closing = {
    id: string;
    month: string;
    status: Exclude<MonthStatus, 'open'>;
    target_minutes: number;
    actual_minutes: number;
    absence_minutes: number;
    adjustment_minutes: number;
    carried_minutes: number;
    total_minutes: number;
    vacation_taken_days: number;
    vacation_remaining_days: number;
    submitted_at: string | null;
    decided_at: string | null;
    decision_note: string | null;
    lock_version: number;
};

/** Für die Schulverwaltung: Arbeit und Abwesenheit nur zusammen, ohne Begründung. */
export type ClosingTotals = Omit<
    Closing,
    'actual_minutes' | 'absence_minutes' | 'decided_at' | 'decision_note'
> & { credited_minutes: number };

export type Month = {
    month: string;
    as_of: string;
    status: MonthStatus;
    closing: Closing | null;
    target_minutes: number;
    actual_minutes: number;
    absence_minutes: number;
    balance_minutes: number;
    adjustment_minutes: number;
    carried_minutes: number;
    total_minutes: number;
    incomplete_days: string[];
    vacation: Vacation;
    days: Day[];
};

export type Schedule = {
    id: string;
    user_id: string;
    valid_from: string;
    valid_until: string | null;
    employment_group: 'staff' | 'teacher';
    workload_percent: number;
    job_title: string | null;
    workdays: number[];
    daily_target_minutes: number | null;
    is_off_in_school_holidays: boolean;
    source: string;
    staffing_release_id: string | null;
    lock_version: number;
};

export type AnnualCategory =
    | 'teaching'
    | 'school'
    | 'collaboration'
    | 'training';

export type AnnualPlan = {
    id: string;
    user_id: string;
    starts_on: string;
    ends_on: string;
    teaching_minutes: number;
    school_minutes: number;
    collaboration_minutes: number;
    training_minutes: number;
    carried_minutes: number;
    lock_version: number;
};

export type AnnualSummary = {
    plan: AnnualPlan;
    reduction_days: number;
    categories: {
        category: AnnualCategory;
        label: string;
        target_minutes: number;
        actual_minutes: number;
    }[];
    target_minutes: number;
    actual_minutes: number;
    balance_minutes: number;
    carry_next_minutes: number;
};

export type AnnualEntry = {
    id: string;
    worked_on: string;
    category: AnnualCategory;
    minutes: number;
    remark: string | null;
    lock_version: number;
};
