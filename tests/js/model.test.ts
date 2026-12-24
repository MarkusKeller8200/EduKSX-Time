import assert from 'node:assert/strict';
import { test } from 'node:test';
import {
    batchBody,
    settle,
    syncPlan,
    undoEntry,
    undoUntil,
    uuid7,
    viewOf,
} from '../../resources/js/stamping/model.ts';
import type { QueueEntry } from '../../resources/js/stamping/model.ts';
import type { Booking, Status } from '../../resources/js/time/types.ts';

const booking = (id: string, kind: Booking['booking_kind'], at: string) => ({
    id,
    booking_kind: kind,
    booked_at: at,
    work_on: at.slice(0, 10),
    booking_type_id: 'art',
    origin: 'app',
    is_offline: false,
    is_clock_deviant: false,
    cancelled_at: null,
});
const status = (date: string, bookings: Booking[]): Status =>
    ({
        account_key: 'ich',
        last_booking: bookings.at(-1) ?? null,
        today: {
            date,
            bookings: bookings.filter((b) => b.work_on === date),
            target_minutes: 504,
            absence_minutes: 0,
        },
        rule: {
            break_steps: [{ after_minutes: 300, break_minutes: 30 }],
            undo_seconds: 120,
        },
    }) as unknown as Status;
const entry = (
    id: string,
    kind: Booking['booking_kind'],
    at: string,
    more: Partial<QueueEntry> = {},
): QueueEntry => ({
    id,
    account_key: 'ich',
    type: 'booking',
    booking_kind: kind,
    booked_at: at,
    booking_type_id: 'art',
    cancelled_at: null,
    rejected: null,
    ...more,
});
const at = (iso: string): number => Date.parse(iso);

void test('ohne Verbindung zählen die Buchungen auf dem Gerät mit', () => {
    const s = status('2027-01-12', [
        booking('a', 'clock_in', '2027-01-12T07:00:00Z'),
    ]);
    const view = viewOf(
        s,
        [entry('b', 'break_start', '2027-01-12T10:00:00Z')],
        at('2027-01-12T10:15:00Z'),
    );
    assert.equal(view.state, 'break');
    assert.equal(view.result.workSeconds, 3 * 3600);
    assert.deepEqual(
        view.today.map((b) => b.isSent),
        [true, false],
    );
});

void test('nach Mitternacht fehlt das Gehen, am neuen Tag ist das Soll unbekannt', () => {
    const s = status('2027-01-12', [
        booking('a', 'clock_in', '2027-01-12T07:00:00Z'),
    ]);
    const view = viewOf(s, [], at('2027-01-13T07:00:00Z'));
    assert.equal(view.state, 'forgotten');
    assert.equal(view.targetMinutes, null);
    const later = viewOf(
        s,
        [
            entry('b', 'clock_out', '2027-01-12T16:00:00Z', {
                type: 'backdate',
            }),
            entry('c', 'clock_in', '2027-01-13T06:55:00Z'),
        ],
        at('2027-01-13T07:00:00Z'),
    );
    assert.equal(later.state, 'in');
    assert.deepEqual(
        later.today.map((b) => b.id),
        ['c'],
    );
});

void test('Rückgängig: gesendet als Storno, ungesendet am Eintrag', () => {
    const s = status('2027-01-12', [
        booking('a', 'clock_in', '2027-01-12T07:00:00Z'),
    ]);
    const now = at('2027-01-12T07:01:00Z');
    const view = viewOf(s, [], now);
    assert.equal(undoUntil(s, view), at('2027-01-12T07:02:00Z'));
    const cancel = undoEntry([], view.last!, 'ich', now);
    assert.equal(cancel.type, 'cancellation');
    assert.equal(viewOf(s, [cancel], now).state, 'out');

    const waiting = entry('b', 'break_start', '2027-01-12T07:00:30Z');
    const undone = undoEntry(
        [waiting],
        viewOf(s, [waiting], now).last!,
        'ich',
        now,
    );
    assert.equal(undone.type, 'booking');
    assert.equal(viewOf(s, [undone], now).state, 'in');
    assert.equal(
        batchBody([undone], now).bookings[0].cancelled_at,
        '2027-01-12T07:01:00Z',
    );
});

void test('Sendeplan: Reihenfolge der Zeit, nur das eigene Konto, Abgelehntes bleibt', () => {
    const plan = syncPlan(
        [
            entry('c', 'clock_in', '2027-01-13T07:00:00Z'),
            entry('a', 'clock_in', '2027-01-12T07:00:00Z'),
            entry('b', 'clock_out', '2027-01-12T16:00:00Z', {
                type: 'backdate',
            }),
            entry('x', 'clock_in', '2027-01-12T07:00:00Z', {
                account_key: 'fremd',
            }),
            entry('y', 'clock_in', '2027-01-12T07:00:00Z', {
                rejected: 'nein',
            }),
        ],
        'ich',
    );
    assert.deepEqual(
        plan.map((s) => [s.type, s.entries.map((e) => e.id)]),
        [
            ['batch', ['a']],
            ['backdate', ['b']],
            ['batch', ['c']],
        ],
    );
});

void test('während des Sendens zurückgenommen: Storno folgt', () => {
    const sent = entry('a', 'clock_in', '2027-01-12T07:00:00Z');
    const undone = { ...sent, cancelled_at: '2027-01-12T07:00:20Z' };
    assert.equal(settle(sent, sent, { id: 'a', result: 'created' }), null);
    assert.equal(
        settle(sent, undone, { id: 'a', result: 'created' })?.type,
        'cancellation',
    );
    assert.equal(
        settle(sent, sent, { id: 'a', result: 'rejected', detail: 'zu alt' })
            ?.rejected,
        'zu alt',
    );
});

void test('Kennung ist eine UUID 7 und zeitlich geordnet', () => {
    const a = uuid7(1_800_000_000_000);
    assert.match(
        a,
        /^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/,
    );
    assert.ok(a < uuid7(1_800_000_000_001));
});
