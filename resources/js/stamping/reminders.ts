import { dateOf, instantOf } from '../time/format.ts';
import type { View } from './model.ts';

/**
 * Hinweise zur Mittagspause ohne Oberfläche: Was ist jetzt fällig? Gleiche Regel wie app/Push/LunchHint.php. Ein Hinweis bucht nie selbst. Einstellung und
 * gezeigte Hinweise bleiben auf dem Gerät.
 */
export type ReminderSettings = {
    isOn: boolean;
    /** Beginn der Mittagspause, Ortszeit der Schule */
    lunchAt: string;
    lunchMinutes: number;
    hasSound: boolean;
    /** Konto, das Hinweise bei geschlossener App eingeschaltet hat; für ein anderes Konto gilt es nicht */
    pushAccount: string | null;
};

export type Reminder = {
    /** Gleicher Schlüssel = gleicher Hinweis, er meldet sich nur einmal */
    key: string;
    /** Gleiche Art ersetzt die vorige Benachrichtigung, auch die vom Server */
    tag: string;
    title: string;
    text: string;
};

const range = (from: number, until: number, step: number): number[] =>
    Array.from(
        { length: Math.floor((until - from) / step) + 1 },
        (_, i) => from + i * step,
    );

const FIRST = 11 * 60 + 45;
const LAST = 12 * 60 + 30;

/** 11:45 bis 12:30 */
export const LUNCH_TIMES = range(FIRST, LAST, 5).map(
    (m) => `${Math.floor(m / 60)}:${String(m % 60).padStart(2, '0')}`,
);
/** 30 bis 60 Minuten */
export const LUNCH_LENGTHS = range(30, 60, 5);

export const DEFAULT_SETTINGS: ReminderSettings = {
    isOn: false,
    lunchAt: '12:00',
    lunchMinutes: 30,
    hasSound: true,
    pushAccount: null,
};

const MINUTE = 60_000;
/** So lange bleibt ein Hinweis fällig, z. B. wenn die App erst später wieder offen ist */
const VALID = 30 * MINUTE;
/** Eine Pause ab dieser Zeit vor dem gewählten Beginn gilt als Mittagspause */
const EARLY = 60 * MINUTE;
/** Eine Pause bis so lange nach dem gewählten Beginn gilt als Mittagspause */
const LATE = 120 * MINUTE;

export function dueReminder(
    view: View,
    settings: ReminderSettings,
    now: number,
): Reminder | null {
    if (!settings.isOn) {
        return null;
    }
    const date = dateOf(now);
    const start = instantOf(date, settings.lunchAt);
    const isLunch = (at: number): boolean =>
        at >= start - EARLY && at <= start + LATE;

    if (view.state === 'break' && view.since !== null && isLunch(view.since)) {
        const end = view.since + settings.lunchMinutes * MINUTE;

        return now >= end && now < end + VALID
            ? {
                  key: `mittag-ende:${view.since}`,
                  tag: 'lunch_end',
                  title: 'Mittagspause zu Ende',
                  text: `${settings.lunchMinutes} Minuten sind um. Weiterarbeiten? Dann «Pause beenden» antippen.`,
              }
            : null;
    }
    const hadLunch = view.today.some(
        (b) =>
            (b.kind === 'break_start' || b.kind === 'clock_out') &&
            isLunch(b.at),
    );

    // wer erst über Mittag kommt, braucht keinen Hinweis
    const isSinceMorning = view.today.some(
        (b) => b.kind === 'clock_in' && b.at < start,
    );

    return view.state === 'in' &&
        isSinceMorning &&
        !hadLunch &&
        now >= start &&
        now < start + VALID
        ? {
              key: `mittag-beginn:${date}`,
              tag: 'lunch_start',
              title: 'Zeit für die Mittagspause',
              text: `Geplant ab ${settings.lunchAt}. Für die Pause «Pause» antippen.`,
          }
        : null;
}

/** Gespeicherte Einstellung lesen; Fehlendes und Ungültiges fällt auf die Vorgabe zurück. */
export function parseSettings(stored: string | null): ReminderSettings {
    let value: Partial<ReminderSettings> = {};
    try {
        value = (JSON.parse(stored ?? '{}') ?? {}) as typeof value;
    } catch {
        // unlesbar: Vorgabe
    }
    const { lunchAt, lunchMinutes } = value;

    return {
        isOn: value.isOn === true,
        lunchAt:
            lunchAt && LUNCH_TIMES.includes(lunchAt)
                ? lunchAt
                : DEFAULT_SETTINGS.lunchAt,
        lunchMinutes:
            lunchMinutes && LUNCH_LENGTHS.includes(lunchMinutes)
                ? lunchMinutes
                : DEFAULT_SETTINGS.lunchMinutes,
        hasSound: value.hasSound !== false,
        pushAccount:
            typeof value.pushAccount === 'string' ? value.pushAccount : null,
    };
}
