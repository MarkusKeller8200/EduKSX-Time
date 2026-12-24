import type { Workplace } from '../time/types.ts';
import type { View } from './model.ts';
import type { Reminder } from './reminders.ts';

/**
 * Arbeitsorte (TIM-F-19): Das Gerät vergleicht seine Position selbst mit den Orten der Schule. Position, Ankunft und
 * Verlassen bleiben auf dem Gerät und gehen nie an den Server (TIM-NF-04).
 */
export type PlaceSettings = {
    /** Konto, das die Arbeitsorte eingeschaltet hat; null = aus. Für ein anderes Konto gilt es nicht. */
    account: string | null;
    /** hint = erinnern, auto = Kommen selbst buchen */
    arrival: 'hint' | 'auto';
    /** Minuten zwischen Ankunft und Hinweis bzw. Buchung */
    offsetMinutes: number;
    onLeave: boolean;
    hasSound: boolean;
};

export type Position = {
    latitude: number;
    longitude: number;
    /** Genauigkeit in Metern */
    accuracy: number;
    at: number;
};

/** Wo ist das Gerät? Gespeichert ohne Koordinaten. */
export type Presence = {
    placeId: string | null;
    name: string;
    /** seit wann am Ort bzw. seit wann weg */
    since: number;
    seenAt: number;
    /** Wechsel miterlebt; sonst war die App beim Ankommen geschlossen */
    isObserved: boolean;
};

export const OFFSETS = [0, 2, 5, 10, 15, 20, 30];

export const DEFAULT_PLACES: PlaceSettings = {
    account: null,
    arrival: 'hint',
    offsetMinutes: 0,
    onLeave: true,
    hasSound: true,
};

const MINUTE = 60_000;
/** Ungenauere Messungen sagen nichts über einen Umkreis ab 50 Metern */
const MAX_ACCURACY = 150;
/** Ohne Messung länger als das gilt die Anwesenheit als neu */
const GAP = 30 * MINUTE;
/** So alt darf die letzte Messung höchstens sein, wenn die App selbst bucht */
const FRESH = 3 * MINUTE;
/** Erst so weit ausserhalb des Umkreises gilt der Ort als verlassen, sonst flattert es am Rand */
const LEAVE_MARGIN = 50;

export function distance(
    a: { latitude: number; longitude: number },
    b: { latitude: number; longitude: number },
): number {
    const rad = Math.PI / 180;
    const x =
        (b.longitude - a.longitude) *
        rad *
        Math.cos(((a.latitude + b.latitude) / 2) * rad);
    const y = (b.latitude - a.latitude) * rad;

    return Math.hypot(x, y) * 6_371_000;
}

export function locate(
    previous: Presence | null,
    position: Position,
    places: Workplace[],
): Presence | null {
    if (position.accuracy > MAX_ACCURACY) {
        return previous;
    }
    const isRecent = previous !== null && position.at - previous.seenAt <= GAP;
    const current = places.find((p) => p.id === previous?.placeId);
    if (
        previous &&
        current &&
        distance(position, current) <=
            current.radius_meters + Math.max(LEAVE_MARGIN, position.accuracy)
    ) {
        return isRecent
            ? { ...previous, seenAt: position.at }
            : {
                  ...previous,
                  since: position.at,
                  seenAt: position.at,
                  isObserved: false,
              };
    }
    const here = places
        .filter((p) => distance(position, p) <= p.radius_meters)
        .sort((a, b) => distance(position, a) - distance(position, b))[0];
    if (here) {
        return {
            placeId: here.id,
            name: here.name,
            since: position.at,
            seenAt: position.at,
            isObserved: isRecent,
        };
    }

    return previous?.placeId === null
        ? { ...previous, seenAt: position.at }
        : {
              placeId: null,
              name: previous?.name ?? '',
              since: position.at,
              seenAt: position.at,
              // zuvor an einem Arbeitsort, auch wenn die App dazwischen geschlossen war
              isObserved: previous !== null,
          };
}

export type PlaceEvent = Reminder & { type: 'arrival' | 'leave' };

export function duePlace(
    view: View,
    presence: Presence | null,
    settings: PlaceSettings,
    now: number,
): PlaceEvent | null {
    if (!presence) {
        return null;
    }
    if (presence.placeId !== null) {
        // Ankunft nicht miterlebt: nur vor der ersten Buchung des Tages, sonst startete nach Feierabend alles neu
        const isArrival =
            view.state === 'out' &&
            (presence.isObserved
                ? !view.last || view.last.at < presence.since
                : view.today.length === 0);

        return isArrival &&
            now >= presence.since + settings.offsetMinutes * MINUTE &&
            now - presence.seenAt <= FRESH
            ? {
                  type: 'arrival',
                  key: `ankunft:${presence.since}`,
                  tag: 'arrival',
                  title: 'Am Arbeitsort angekommen',
                  text: `${presence.name}: Für den Start «Kommen» antippen.`,
              }
            : null;
    }

    return settings.onLeave &&
        presence.isObserved &&
        view.state === 'in' &&
        view.last !== null &&
        view.last.at < presence.since
        ? {
              type: 'leave',
              key: `verlassen:${presence.since}`,
              tag: 'leave',
              title: 'Arbeitsort verlassen',
              text: 'Feierabend? Dann «Gehen» antippen.',
          }
        : null;
}

export function parsePlaces(stored: string | null): PlaceSettings {
    let value: Partial<PlaceSettings> = {};
    try {
        value = (JSON.parse(stored ?? '{}') ?? {}) as typeof value;
    } catch {
        // unlesbar: Vorgabe
    }
    const { offsetMinutes } = value;

    return {
        account: typeof value.account === 'string' ? value.account : null,
        arrival: value.arrival === 'auto' ? 'auto' : 'hint',
        offsetMinutes:
            offsetMinutes !== undefined && OFFSETS.includes(offsetMinutes)
                ? offsetMinutes
                : DEFAULT_PLACES.offsetMinutes,
        onLeave: value.onLeave !== false,
        hasSound: value.hasSound !== false,
    };
}
