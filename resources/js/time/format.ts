/**
 * Zeit und Dauer für Menschen. Arbeitstage gelten in der Zeitzone der Schule (config/time.php), auch wenn das Gerät
 * auf Reisen ist.
 */
export const TIME_ZONE = 'Europe/Zurich';

const parts = new Intl.DateTimeFormat('en-CA', {
    timeZone: TIME_ZONE,
    year: 'numeric',
    month: '2-digit',
    day: '2-digit',
    hour: '2-digit',
    minute: '2-digit',
    second: '2-digit',
    hourCycle: 'h23',
});

function local(ms: number): { date: string; time: string; seconds: string } {
    const map = Object.fromEntries(
        parts.formatToParts(new Date(ms)).map((p) => [p.type, p.value]),
    );

    return {
        date: `${map.year}-${map.month}-${map.day}`,
        time: `${map.hour}:${map.minute}`,
        seconds: map.second,
    };
}

export const dateOf = (at: number | string): string =>
    local(typeof at === 'string' ? Date.parse(at) : at).date;

export const clock = (at: number | string): string =>
    local(typeof at === 'string' ? Date.parse(at) : at).time;

/** Ortszeit («2027-01-12», «07:30») als Zeitpunkt; in der Lücke der Sommerzeit gilt die Zeit danach. */
export function instantOf(date: string, time: string): number {
    const asUtc = Date.parse(`${date}T${time}:00Z`);
    const offsetAt = (ms: number): number => {
        const at = local(ms);

        return Date.parse(`${at.date}T${at.time}:${at.seconds}Z`) - ms;
    };
    const first = asUtc - offsetAt(asUtc);

    return asUtc - offsetAt(first);
}

export const isoSeconds = (ms: number): string =>
    new Date(Math.floor(ms / 1000) * 1000).toISOString().replace('.000Z', 'Z');

/** Tag ohne Uhrzeit als Datum rechnen (Mittag UTC, darum nie ein Tageswechsel). */
const noon = (date: string): Date => new Date(`${date}T12:00:00Z`);

export function addDays(date: string, days: number): string {
    const at = noon(date);
    at.setUTCDate(at.getUTCDate() + days);

    return at.toISOString().slice(0, 10);
}

/** 1 = Montag … 7 = Sonntag */
export const weekday = (date: string): number => noon(date).getUTCDay() || 7;

export const WEEKDAYS = ['Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa', 'So'];

const formatter = (options: Intl.DateTimeFormatOptions) =>
    new Intl.DateTimeFormat('de-CH', { timeZone: 'UTC', ...options });
const long = formatter({
    weekday: 'long',
    day: 'numeric',
    month: 'long',
    year: 'numeric',
});
const monthLong = formatter({ month: 'long', year: 'numeric' });

/** Dienstag, 12. Januar 2027 */
export const dateLong = (date: string): string => long.format(noon(date));

/** Di 12.1. */
export function dateShort(date: string): string {
    const [, month, day] = date.split('-').map(Number);

    return `${WEEKDAYS[weekday(date) - 1]} ${day}.${month}.`;
}

/** 12.1.2027 */
export function dateNumeric(date: string): string {
    const [year, month, day] = date.split('-').map(Number);

    return `${day}.${month}.${year}`;
}

export const period = (from: string, until: string): string =>
    from === until
        ? dateNumeric(from)
        : `${dateNumeric(from)} bis ${dateNumeric(until)}`;

/** Januar 2027 */
export const monthName = (month: string): string =>
    monthLong.format(noon(`${month}-01`));

export function addMonths(month: string, count: number): string {
    const [year, number] = month.split('-').map(Number);
    const index = year * 12 + number - 1 + count;

    return `${Math.floor(index / 12)}-${String((index % 12) + 1).padStart(2, '0')}`;
}

/** 8:24 */
export function duration(minutes: number): string {
    const value = Math.abs(Math.round(minutes));

    return `${minutes < 0 && value > 0 ? '−' : ''}${Math.floor(value / 60)}:${String(value % 60).padStart(2, '0')}`;
}

/** +0:24, −1:10, ±0:00 */
export function balance(minutes: number): string {
    const value = Math.round(minutes);

    return value === 0
        ? '±0:00'
        : value > 0
          ? `+${duration(value)}`
          : duration(value);
}

/** 7:05:09 */
export function stopwatch(seconds: number): string {
    const value = Math.max(0, Math.floor(seconds));

    return `${duration(Math.floor(value / 60))}:${String(value % 60).padStart(2, '0')}`;
}

/** «8:24», «8.4» oder «8,4» Stunden in Minuten; null, wenn unlesbar */
export function parseDuration(text: string): number | null {
    const value = text.trim().replace('−', '-');
    const match = /^([+-]?)(\d{1,5}):([0-5]\d)$/.exec(value);
    if (match) {
        const minutes = Number(match[2]) * 60 + Number(match[3]);

        return match[1] === '-' && minutes > 0 ? -minutes : minutes;
    }
    if (/^[+-]?\d{1,5}([.,]\d{1,2})?$/.test(value)) {
        return Math.round(Number(value.replace(',', '.')) * 60);
    }

    return null;
}

/** 12.5 Tage, 1 Tag */
export const days = (value: number): string =>
    `${String(value).replace('-', '−')} ${Math.abs(value) === 1 ? 'Tag' : 'Tage'}`;
