import type { BookingKind, BreakStep, SegmentType } from './types.ts';

/**
 * Tagesberechnung auf dem Gerät, gleich wie app/Time/DayCalculator.php (KONZEPT-TIME §6): die laufende Anzeige rechnet
 * so auch ohne Verbindung. Beide Seiten prüfen tests/fixtures/day-calculation.json. Zeitpunkte in Sekunden (Unix).
 */
export type Point = { kind: BookingKind; at: number };
export type Segment = { type: SegmentType; from: number; until: number };

export type DayResult = {
    segments: Segment[];
    workSeconds: number;
    stampedBreakSeconds: number;
    legalBreakSeconds: number;
    isOpen: boolean;
};

export function calculate(
    points: Point[],
    steps: BreakStep[],
    now: number | null,
): DayResult {
    const { blocks, openFrom, breakFrom } = blocksOf(points);
    if (openFrom !== null && now !== null) {
        blocks.push([openFrom, Math.max(openFrom, now)]);
    }
    const running =
        breakFrom !== null && now !== null ? Math.max(0, now - breakFrom) : 0;

    return segmentsOf(
        blocks,
        steps,
        running,
        openFrom !== null || breakFrom !== null,
    );
}

/** Ablauf ab jetzt ohne weiteren Unterbruch: Wann ist das Soll erreicht, wo liegt die gesetzliche Pause? */
export function forecast(
    points: Point[],
    steps: BreakStep[],
    targetMinutes: number,
    now: number,
): { reachedAt: number | null; legalBreaks: Segment[] } {
    const { blocks, openFrom, breakFrom } = blocksOf(points);
    if (openFrom === null && breakFrom === null) {
        return { reachedAt: null, legalBreaks: [] };
    }
    blocks.push([
        openFrom ?? Math.max(now, breakFrom ?? now),
        Math.max(now, openFrom ?? breakFrom ?? now) + 86400,
    ]);
    const { segments } = segmentsOf(blocks, steps, 0, true);
    let reachedAt: number | null = null;
    let sum = 0;
    for (const segment of segments) {
        if (segment.type !== 'work' || targetMinutes <= 0) {
            continue;
        }
        const seconds = segment.until - segment.from;
        if (sum + seconds >= targetMinutes * 60) {
            reachedAt = segment.from + targetMinutes * 60 - sum;
            break;
        }
        sum += seconds;
    }

    return {
        reachedAt,
        legalBreaks: segments.filter(
            (s) =>
                s.type === 'legal_break' &&
                s.until > now &&
                (reachedAt === null || s.from < reachedAt),
        ),
    };
}

export function allowedAfter(kind: BookingKind | null): BookingKind[] {
    switch (kind) {
        case 'clock_in':
        case 'break_end':
            return ['break_start', 'clock_out'];
        case 'break_start':
            return ['break_end', 'clock_out'];
        default:
            return ['clock_in'];
    }
}

export function isValidSequence(points: Point[]): boolean {
    return points.every((point, i) => {
        const previous = i > 0 ? points[i - 1] : null;

        return (
            allowedAfter(previous?.kind ?? null).includes(point.kind) &&
            (previous === null || point.at >= previous.at)
        );
    });
}

type Block = [from: number, until: number];

function blocksOf(points: Point[]): {
    blocks: Block[];
    openFrom: number | null;
    breakFrom: number | null;
} {
    const blocks: Block[] = [];
    let openFrom: number | null = null;
    let breakFrom: number | null = null;
    for (const { kind, at } of points) {
        if (kind === 'clock_in' || kind === 'break_end') {
            openFrom = at;
            breakFrom = null;
            continue;
        }
        if (openFrom !== null) {
            blocks.push([openFrom, Math.max(openFrom, at)]);
            openFrom = null;
        }
        breakFrom = kind === 'break_start' ? at : null;
    }

    return { blocks, openFrom, breakFrom };
}

function segmentsOf(
    blocks: Block[],
    steps: BreakStep[],
    runningBreak: number,
    isOpen: boolean,
): DayResult {
    const stamped = blocks.reduce(
        (sum, [from], i) =>
            sum + (i > 0 ? Math.max(0, from - blocks[i - 1][1]) : 0),
        runningBreak,
    );
    const segments: Segment[] = [];
    const add = (type: SegmentType, from: number, until: number): void => {
        const last = segments.at(-1);
        if (last && last.type === type && last.until === from) {
            last.until = until;
        } else {
            segments.push({ type, from, until });
        }
    };
    let work = 0;
    let legal = 0;
    let previous: number | null = null;
    for (const [from, until] of blocks) {
        if (previous !== null && from > previous) {
            add('break', previous, from);
        }
        let cursor = from;
        while (cursor < until) {
            const missing = requiredBreak(steps, work) - stamped - legal;
            let end: number;
            if (missing > 0) {
                end = Math.min(until, cursor + missing);
                add('legal_break', cursor, end);
                legal += end - cursor;
            } else {
                const next = nextStep(steps, work);
                end =
                    next === null
                        ? until
                        : Math.min(until, cursor + next - work);
                add('work', cursor, end);
                work += end - cursor;
            }
            cursor = end;
        }
        previous = until;
    }

    return {
        segments,
        workSeconds: work,
        stampedBreakSeconds: stamped,
        legalBreakSeconds: legal,
        isOpen,
    };
}

function requiredBreak(steps: BreakStep[], work: number): number {
    return Math.max(
        0,
        ...steps
            .filter((step) => work >= step.after_minutes * 60)
            .map((step) => step.break_minutes * 60),
    );
}

function nextStep(steps: BreakStep[], work: number): number | null {
    const later = steps
        .map((step) => step.after_minutes * 60)
        .filter((after) => after > work);

    return later.length > 0 ? Math.min(...later) : null;
}
