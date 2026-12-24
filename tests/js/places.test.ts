import assert from 'node:assert/strict';
import { test } from 'node:test';
import {
    DEFAULT_PLACES,
    distance,
    duePlace,
    locate,
    parsePlaces,
} from '../../resources/js/stamping/places.ts';
import type {
    PlaceSettings,
    Presence,
} from '../../resources/js/stamping/places.ts';
import type { View } from '../../resources/js/stamping/model.ts';
import type { ClockState, Workplace } from '../../resources/js/time/types.ts';

const school: Workplace = {
    id: 'schule',
    name: 'Schulhaus Muster',
    latitude: 47.376888,
    longitude: 8.541694,
    radius_meters: 100,
    is_active: true,
    lock_version: 1,
};
const MIN = 60_000;
/** Messung so viele Meter nördlich des Schulhauses */
const north = (meters: number, at: number, accuracy = 10) => ({
    latitude: school.latitude + meters / 111_195,
    longitude: school.longitude,
    accuracy,
    at,
});
const walk = (...steps: [number, number, number?][]): Presence | null =>
    steps.reduce<Presence | null>(
        (p, [meters, at, accuracy]) =>
            locate(p, north(meters, at, accuracy), [school]),
        null,
    );
const view = (state: ClockState, last?: number, today = 0): View =>
    ({
        state,
        last: last === undefined ? null : { at: last },
        today: Array(today).fill({}),
    }) as unknown as View;
const on: PlaceSettings = { ...DEFAULT_PLACES, account: 'ich' };

void test('Abstand in Metern', () => {
    assert.equal(Math.round(distance(school, north(250, 0))), 250);
    const east = { latitude: 47.376888, longitude: 8.541694 + 0.01 };
    assert.ok(Math.abs(distance(school, east) - 753) < 3);
});

void test('Ankunft: Hinweis nach dem Versatz, solange die Messung frisch ist', () => {
    const p = walk([800, 0], [50, 5 * MIN]);
    assert.equal(p?.isObserved, true);
    assert.equal(duePlace(view('out'), p, on, 5 * MIN)?.type, 'arrival');
    const later = { ...on, offsetMinutes: 5 };
    const still = locate(p, north(40, 10 * MIN), [school]);
    assert.equal(duePlace(view('out'), still, later, 9 * MIN), null);
    assert.equal(
        duePlace(view('out'), still, later, 10 * MIN)?.type,
        'arrival',
    );
    assert.equal(duePlace(view('out'), p, later, 10 * MIN), null);
    assert.equal(duePlace(view('in', 0, 1), still, on, 10 * MIN), null);
});

void test('Nach Feierabend am Arbeitsort startet nichts neu', () => {
    const p = walk([800, 0], [50, 5 * MIN]);
    assert.equal(duePlace(view('out', 6 * MIN, 2), p, on, 7 * MIN), null);
    // App nach langer Pause am gleichen Ort wieder geöffnet
    const back = locate(p, north(50, 600 * MIN), [school]);
    assert.equal(back?.isObserved, false);
    assert.equal(
        duePlace(view('out', 500 * MIN, 2), back, on, 600 * MIN),
        null,
    );
    // am nächsten Morgen ohne Buchung schon
    assert.equal(
        duePlace(view('out', 500 * MIN, 0), back, on, 600 * MIN)?.type,
        'arrival',
    );
});

void test('Zurück von auswärts nach dem Gehen zählt als neue Ankunft', () => {
    const p = walk([50, 0], [500, 20 * MIN], [50, 40 * MIN]);
    assert.equal(
        duePlace(view('out', 19 * MIN, 2), p, on, 40 * MIN)?.type,
        'arrival',
    );
});

void test('Am Rand und bei ungenauer Messung flattert nichts', () => {
    const p = walk([50, 0], [140, MIN], [900, 2 * MIN, 500]);
    assert.equal(p?.placeId, 'schule');
    assert.equal(p?.since, 0);
});

void test('Verlassen: nur eingestempelt und nur, wenn seither nichts gebucht ist', () => {
    const p = walk([50, 0], [400, 30 * MIN]);
    assert.equal(p?.placeId, null);
    assert.equal(duePlace(view('in', MIN, 1), p, on, 30 * MIN)?.type, 'leave');
    assert.equal(duePlace(view('in', 31 * MIN, 3), p, on, 32 * MIN), null);
    assert.equal(duePlace(view('break', MIN, 2), p, on, 30 * MIN), null);
    assert.equal(duePlace(view('out', MIN, 2), p, on, 30 * MIN), null);
    assert.equal(
        duePlace(view('in', MIN, 1), p, { ...on, onLeave: false }, 30 * MIN),
        null,
    );
    // nie an einem Arbeitsort gewesen, z. B. Homeoffice
    assert.equal(
        duePlace(view('in', 0, 1), walk([5000, MIN]), on, 2 * MIN),
        null,
    );
});

void test('Verlassen bei geschlossener App fällt beim nächsten Öffnen auf', () => {
    const p = walk([50, 0], [4000, 300 * MIN]);
    assert.equal(duePlace(view('in', MIN, 1), p, on, 300 * MIN)?.type, 'leave');
});

void test('Gespeichert wird nie eine Koordinate', () => {
    assert.deepEqual(Object.keys(walk([50, 0]) ?? {}).sort(), [
        'isObserved',
        'name',
        'placeId',
        'seenAt',
        'since',
    ]);
});

void test('Einstellung: Ungültiges fällt auf die Vorgabe zurück', () => {
    assert.deepEqual(parsePlaces(null), DEFAULT_PLACES);
    assert.deepEqual(parsePlaces('kaputt'), DEFAULT_PLACES);
    assert.deepEqual(parsePlaces('{"arrival":"x","offsetMinutes":7}'), {
        ...DEFAULT_PLACES,
    });
});
