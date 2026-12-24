import { calculate, forecast } from '../time/calculate.ts';
import type { DayResult, Point, Segment } from '../time/calculate.ts';
import { dateOf, isoSeconds } from '../time/format.ts';
import type { BookingKind, ClockState, Status } from '../time/types.ts';

/**
 * Regeln der Stempel-App ohne Oberfläche und ohne Speicher: Was zeigt das Gerät, und was muss noch zum Server?
 * Jede Buchung erhält ihre Kennung auf dem Gerät; mehrfaches Senden ist darum folgenlos (TIM-NF-01).
 */
export type QueueEntry = {
    id: string;
    /** Pseudonym des Kontos; eine Warteschlange geht nie an ein anderes Konto */
    account_key: string;
    type: 'booking' | 'backdate' | 'cancellation';
    booking_kind: BookingKind;
    booked_at: string;
    booking_type_id: string | null;
    cancelled_at: string | null;
    /** Vom Server abgelehnt: bleibt sichtbar, bis die Person den Hinweis schliesst */
    rejected: string | null;
};

/** Eine Buchung, wie die App sie zeigt: vom Server bestätigt oder noch auf dem Gerät */
export type LocalBooking = {
    id: string;
    kind: BookingKind;
    at: number;
    workOn: string;
    typeId: string | null;
    isSent: boolean;
    isBackdated: boolean;
};

export type View = {
    state: ClockState;
    last: LocalBooking | null;
    /** Beginn des laufenden Abschnitts in Millisekunden */
    since: number | null;
    today: LocalBooking[];
    result: DayResult;
    /** Soll abzüglich Abwesenheit; null, wenn das Gerät den heutigen Tag noch nicht kennt */
    targetMinutes: number | null;
    absenceMinutes: number;
    balanceMinutes: number | null;
    reachedAt: number | null;
    legalBreaks: Segment[];
    isLegalBreakNow: boolean;
};

const seconds = (ms: number): number => Math.floor(ms / 1000);

/** Bestätigte Buchungen und Warteschlange zusammen, nach Zeit geordnet. */
export function mergeBookings(
    status: Status,
    queue: QueueEntry[],
): LocalBooking[] {
    const cancelled = new Set(
        queue
            .filter((entry) => entry.type === 'cancellation' && !entry.rejected)
            .map((entry) => entry.id),
    );
    const merged = new Map<string, LocalBooking>();
    const server = [...status.today.bookings];
    if (status.last_booking) {
        server.push(status.last_booking);
    }
    for (const booking of server) {
        if (!booking.cancelled_at && !cancelled.has(booking.id)) {
            merged.set(booking.id, {
                id: booking.id,
                kind: booking.booking_kind,
                at: Date.parse(booking.booked_at),
                workOn: booking.work_on,
                typeId: booking.booking_type_id,
                isSent: true,
                isBackdated: booking.origin === 'backdated',
            });
        }
    }
    let workOn = [...merged.values()].sort(byTime).at(-1)?.workOn ?? null;
    let typeId = [...merged.values()].sort(byTime).at(-1)?.typeId ?? null;
    for (const entry of queue
        .filter((e) => e.account_key === status.account_key)
        .sort((a, b) => a.booked_at.localeCompare(b.booked_at))) {
        if (
            entry.type === 'cancellation' ||
            entry.cancelled_at ||
            entry.rejected ||
            merged.has(entry.id)
        ) {
            continue;
        }
        const at = Date.parse(entry.booked_at);
        if (entry.booking_kind === 'clock_in' || workOn === null) {
            workOn = dateOf(at);
            typeId = entry.booking_type_id;
        }
        merged.set(entry.id, {
            id: entry.id,
            kind: entry.booking_kind,
            at,
            workOn,
            typeId: entry.booking_type_id ?? typeId,
            isSent: false,
            isBackdated: entry.type === 'backdate',
        });
    }

    return [...merged.values()].sort(byTime);
}

// Kommt von zwei Buchungen in derselben Sekunde keine zuerst, entscheidet der Ablauf eines Tages
const ORDER: BookingKind[] = [
    'clock_in',
    'break_start',
    'break_end',
    'clock_out',
];
const byTime = (a: LocalBooking, b: LocalBooking): number =>
    a.at - b.at || ORDER.indexOf(a.kind) - ORDER.indexOf(b.kind);

export function viewOf(status: Status, queue: QueueEntry[], now: number): View {
    const date = dateOf(now);
    const all = mergeBookings(status, queue);
    const last = all.at(-1) ?? null;
    const today = all.filter((booking) => booking.workOn === date);
    const points: Point[] = today.map((b) => ({
        kind: b.kind,
        at: seconds(b.at),
    }));
    const steps = status.rule.break_steps;
    const result = calculate(points, steps, seconds(now));
    const state: ClockState =
        !last || last.kind === 'clock_out'
            ? 'out'
            : last.workOn !== date
              ? 'forgotten'
              : last.kind === 'break_start'
                ? 'break'
                : 'in';
    const isKnownDay = status.today.date === date;
    const absenceMinutes = isKnownDay ? status.today.absence_minutes : 0;
    const targetMinutes = isKnownDay
        ? Math.max(0, status.today.target_minutes - absenceMinutes)
        : null;
    const next =
        state === 'in' || state === 'break'
            ? forecast(points, steps, targetMinutes ?? 0, seconds(now))
            : { reachedAt: null, legalBreaks: [] };
    const lastSegment = result.segments.at(-1);

    return {
        state,
        last,
        since: last?.at ?? null,
        today,
        result,
        targetMinutes,
        absenceMinutes,
        balanceMinutes:
            targetMinutes === null
                ? null
                : Math.round(result.workSeconds / 60) - targetMinutes,
        reachedAt: next.reachedAt,
        legalBreaks: next.legalBreaks,
        isLegalBreakNow:
            state === 'in' &&
            lastSegment?.type === 'legal_break' &&
            lastSegment.until >= seconds(now),
    };
}

/** Bis wann (ms) lässt sich die letzte Buchung zurücknehmen? */
export function undoUntil(status: Status, view: View): number | null {
    const last = view.last;
    if (!last || last.isBackdated) {
        return null;
    }

    return last.at + status.rule.undo_seconds * 1000;
}

/**
 * Letzte Buchung zurücknehmen: noch nicht gesendete erhalten den Zeitpunkt des Stornos und gehen so ins Protokoll,
 * gesendete werden beim Server storniert.
 */
export function undoEntry(
    queue: QueueEntry[],
    booking: LocalBooking,
    accountKey: string,
    now: number,
): QueueEntry {
    const waiting = queue.find(
        (entry) => entry.id === booking.id && entry.type === 'booking',
    );

    return waiting
        ? { ...waiting, cancelled_at: isoSeconds(now) }
        : {
              id: booking.id,
              account_key: accountKey,
              type: 'cancellation',
              booking_kind: booking.kind,
              booked_at: isoSeconds(booking.at),
              booking_type_id: booking.typeId,
              cancelled_at: isoSeconds(now),
              rejected: null,
          };
}

export type SyncStep =
    | { type: 'batch'; entries: QueueEntry[] }
    | { type: 'backdate'; entries: [QueueEntry] };

export const BATCH_LIMIT = 100;

/** Sendeplan in zeitlicher Reihenfolge; ein nachgetragenes Gehen geht allein, zwischen den Sammelsendungen. */
export function syncPlan(queue: QueueEntry[], accountKey: string): SyncStep[] {
    const steps: SyncStep[] = [];
    for (const entry of queue
        .filter((e) => e.account_key === accountKey && !e.rejected)
        .sort((a, b) => a.booked_at.localeCompare(b.booked_at))) {
        const current = steps.at(-1);
        if (entry.type === 'backdate') {
            steps.push({ type: 'backdate', entries: [entry] });
        } else if (
            current?.type === 'batch' &&
            current.entries.length < BATCH_LIMIT
        ) {
            current.entries.push(entry);
        } else {
            steps.push({ type: 'batch', entries: [entry] });
        }
    }

    return steps;
}

export function batchBody(entries: QueueEntry[], now: number) {
    return {
        sent_at: isoSeconds(now),
        bookings: entries
            .filter((entry) => entry.type === 'booking')
            .map((entry) => ({
                id: entry.id,
                booking_kind: entry.booking_kind,
                booked_at: entry.booked_at,
                booking_type_id: entry.booking_type_id,
                cancelled_at: entry.cancelled_at,
            })),
        cancellations: entries
            .filter((entry) => entry.type === 'cancellation')
            .map((entry) => ({
                booking_id: entry.id,
                cancelled_at: entry.cancelled_at,
            })),
    };
}

export type EntryResult = { id: string; result: string; detail?: string };

/**
 * Was wird aus einem gesendeten Eintrag? null = erledigt. Wurde er während des Sendens zurückgenommen, bleibt ein
 * Storno übrig, denn der Server kennt die Buchung nun ohne Storno.
 */
export function settle(
    sent: QueueEntry,
    current: QueueEntry | undefined,
    result: EntryResult,
): QueueEntry | null {
    if (result.result === 'rejected') {
        return {
            ...(current ?? sent),
            rejected: result.detail ?? 'Die Buchung wurde abgelehnt.',
        };
    }
    if (
        sent.type === 'booking' &&
        !sent.cancelled_at &&
        current?.cancelled_at
    ) {
        return { ...current, type: 'cancellation' };
    }

    return null;
}

/** UUID Version 7 (zeitlich geordnet, RFC 9562), wie die Kennungen des Servers. */
export function uuid7(
    now: number,
    random: Uint8Array = crypto.getRandomValues(new Uint8Array(10)),
): string {
    const bytes = [
        ...[40, 32, 24, 16, 8, 0].map((s) => Math.floor(now / 2 ** s) % 256),
        ...random,
    ];
    bytes[6] = (bytes[6] & 0x0f) | 0x70;
    bytes[8] = (bytes[8] & 0x3f) | 0x80;
    const hex = bytes.map((b) => b.toString(16).padStart(2, '0')).join('');

    return [
        hex.slice(0, 8),
        hex.slice(8, 12),
        hex.slice(12, 16),
        hex.slice(16, 20),
        hex.slice(20),
    ].join('-');
}
