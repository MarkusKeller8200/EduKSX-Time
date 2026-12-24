import assert from 'node:assert/strict';
import { test } from 'node:test';
import * as f from '../../resources/js/time/format.ts';

void test('Ortszeit der Schule, unabhängig vom Gerät', () => {
    assert.equal(f.dateOf('2027-01-12T23:30:00Z'), '2027-01-13');
    assert.equal(f.clock('2027-07-12T06:05:00Z'), '08:05');
    assert.equal(
        f.isoSeconds(f.instantOf('2027-01-12', '07:30')),
        '2027-01-12T06:30:00Z',
    );
    assert.equal(
        f.isoSeconds(f.instantOf('2027-07-12', '07:30')),
        '2027-07-12T05:30:00Z',
    );
    // Tag der Umstellung auf Sommerzeit
    assert.equal(
        f.isoSeconds(f.instantOf('2027-03-28', '08:00')),
        '2027-03-28T06:00:00Z',
    );
});

void test('Dauer lesen und schreiben', () => {
    assert.equal(f.duration(504), '8:24');
    assert.deepEqual(
        [f.balance(24), f.balance(-70), f.balance(0)],
        ['+0:24', '−1:10', '±0:00'],
    );
    assert.equal(f.stopwatch(3661), '1:01:01');
    assert.deepEqual(
        ['8:24', '8.4', '8,4', '-1:30', 'x', '8:70'].map(f.parseDuration),
        [504, 504, 504, -90, null, null],
    );
});

void test('Datum', () => {
    assert.equal(f.dateLong('2027-01-12'), 'Dienstag, 12. Januar 2027');
    assert.equal(f.dateShort('2027-01-17'), 'So 17.1.');
    assert.equal(f.addDays('2027-02-28', 1), '2027-03-01');
    assert.deepEqual(
        [f.addMonths('2027-01', -1), f.addMonths('2027-12', 1)],
        ['2026-12', '2028-01'],
    );
});
