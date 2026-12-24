import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';
import {
    DEFAULT_SETTINGS,
    dueReminder,
    LUNCH_LENGTHS,
    LUNCH_TIMES,
    parseSettings,
} from '../../resources/js/stamping/reminders.ts';
import type { View } from '../../resources/js/stamping/model.ts';
import { instantOf } from '../../resources/js/time/format.ts';
import type { BookingKind, ClockState } from '../../resources/js/time/types.ts';

const fixture = JSON.parse(
    readFileSync(
        new URL('../fixtures/lunch-hints.json', import.meta.url),
        'utf8',
    ),
) as { cases: unknown[] };
const at = (time: string): number => instantOf('2027-01-12', time);
const view = (state: ClockState, ...today: [BookingKind, string][]): View => {
    const bookings = today.map(([kind, time]) => ({ kind, at: at(time) }));

    return {
        state,
        since: bookings.at(-1)?.at ?? null,
        today: bookings,
    } as unknown as View;
};
const on = { ...DEFAULT_SETTINGS, isOn: true };
type Case = {
    name: string;
    bookings: [BookingKind, string][];
    lunch_at: string;
    minutes: number;
    now: string;
    expected: string | null;
};

void test('Auswahl: 11:45 bis 12:30 und 30 bis 60 Minuten', () => {
    assert.deepEqual([LUNCH_TIMES[0], LUNCH_TIMES.at(-1)], ['11:45', '12:30']);
    assert.deepEqual([LUNCH_LENGTHS[0], LUNCH_LENGTHS.at(-1)], [30, 60]);
});

void test('Gemeinsame Beispiele mit dem Server', () => {
    for (const c of fixture.cases as Case[]) {
        const last = c.bookings.at(-1)?.[0];
        const state =
            !last || last === 'clock_out'
                ? 'out'
                : last === 'break_start'
                  ? 'break'
                  : 'in';
        const settings = {
            ...on,
            lunchAt: c.lunch_at,
            lunchMinutes: c.minutes,
        };
        const due = dueReminder(
            view(state, ...c.bookings),
            settings,
            at(c.now),
        );
        assert.equal(due?.tag ?? null, c.expected, c.name);
        assert.equal(
            dueReminder(
                view(state, ...c.bookings),
                { ...settings, isOn: false },
                at(c.now),
            ),
            null,
        );
    }
});

void test('Einstellung: Ungültiges fällt auf die Vorgabe zurück', () => {
    assert.deepEqual(parseSettings(null), DEFAULT_SETTINGS);
    assert.deepEqual(parseSettings('kaputt'), DEFAULT_SETTINGS);
    assert.deepEqual(
        parseSettings('{"isOn":true,"lunchAt":"15:00","lunchMinutes":5}'),
        on,
    );
    const own = {
        isOn: true,
        lunchAt: '12:15',
        lunchMinutes: 60,
        hasSound: false,
        pushAccount: 'ich',
    };
    assert.deepEqual(parseSettings(JSON.stringify(own)), own);
});
