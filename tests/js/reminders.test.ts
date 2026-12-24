import assert from 'node:assert/strict';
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
const key = (v: View, time: string, settings = on): string | undefined =>
    dueReminder(v, settings, at(time))?.key.split(':')[0];

void test('Auswahl: 11:45 bis 12:30 und 30 bis 60 Minuten', () => {
    assert.deepEqual([LUNCH_TIMES[0], LUNCH_TIMES.at(-1)], ['11:45', '12:30']);
    assert.deepEqual([LUNCH_LENGTHS[0], LUNCH_LENGTHS.at(-1)], [30, 60]);
});

void test('Beginn der Mittagspause: nur eingestempelt, ab der gewählten Zeit, eine halbe Stunde lang', () => {
    const working = view('in', ['clock_in', '07:30']);
    assert.equal(key(working, '11:59'), undefined);
    assert.equal(key(working, '12:00'), 'mittag-beginn');
    assert.equal(key(working, '12:29'), 'mittag-beginn');
    assert.equal(key(working, '12:30'), undefined);
    assert.equal(
        key(working, '12:30', { ...on, lunchAt: '12:30' }),
        'mittag-beginn',
    );
    assert.equal(key(working, '12:00', DEFAULT_SETTINGS), undefined);
    assert.equal(key(view('out'), '12:00'), undefined);
});

void test('Kein Hinweis nach einer frühen Mittagspause, wohl aber nach der Znünipause', () => {
    assert.equal(
        key(
            view(
                'in',
                ['clock_in', '07:30'],
                ['break_start', '11:15'],
                ['break_end', '11:50'],
            ),
            '12:00',
        ),
        undefined,
    );
    assert.equal(
        key(
            view(
                'in',
                ['clock_in', '07:30'],
                ['break_start', '09:30'],
                ['break_end', '09:45'],
            ),
            '12:00',
        ),
        'mittag-beginn',
    );
});

void test('Ende der Mittagspause zählt ab der gestempelten Pause', () => {
    const lunch = view(
        'break',
        ['clock_in', '07:30'],
        ['break_start', '12:10'],
    );
    const long = { ...on, lunchMinutes: 45 };
    assert.equal(key(lunch, '12:54', long), undefined);
    assert.equal(key(lunch, '12:55', long), 'mittag-ende');
    assert.equal(key(lunch, '13:25', long), undefined);
    assert.equal(
        key(
            view('break', ['clock_in', '07:30'], ['break_start', '09:30']),
            '10:05',
        ),
        undefined,
    );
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
    };
    assert.deepEqual(parseSettings(JSON.stringify(own)), own);
});
