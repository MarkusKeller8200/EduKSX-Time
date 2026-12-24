import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';
import { calculate, forecast } from '../../resources/js/time/calculate.ts';
import type { BookingKind, BreakStep } from '../../resources/js/time/types.ts';

type Case = {
    name: string;
    break_steps: BreakStep[];
    points: { kind: BookingKind; at: string }[];
    now: string | null;
    expected: Record<string, number | boolean>;
};
const { cases } = JSON.parse(
    readFileSync(
        new URL('../fixtures/day-calculation.json', import.meta.url),
        'utf8',
    ),
) as { cases: Case[] };
const seconds = (iso: string): number => Date.parse(iso) / 1000;

for (const c of cases) {
    void test(`Tagesberechnung wie auf dem Server: ${c.name}`, () => {
        const r = calculate(
            c.points.map((p) => ({ kind: p.kind, at: seconds(p.at) })),
            c.break_steps,
            c.now === null ? null : seconds(c.now),
        );
        const minutes = (value: number): number => Math.round(value / 60);
        assert.equal(minutes(r.workSeconds), c.expected.actual_minutes);
        assert.equal(
            minutes(r.stampedBreakSeconds),
            c.expected.stamped_break_minutes,
        );
        assert.equal(
            minutes(r.legalBreakSeconds),
            c.expected.legal_break_minutes,
        );
        assert.equal(r.isOpen, c.expected.is_open);
    });
}

void test('Vorschau: gesetzliche Pause verschiebt das Ende', () => {
    const at = seconds('2027-01-12T07:00:00Z');
    const r = forecast(
        [{ kind: 'clock_in', at }],
        [{ after_minutes: 300, break_minutes: 30 }],
        504,
        at + 3600,
    );
    assert.equal(r.reachedAt, at + (504 + 30) * 60);
    assert.deepEqual(r.legalBreaks, [
        { type: 'legal_break', from: at + 18000, until: at + 19800 },
    ]);
});
