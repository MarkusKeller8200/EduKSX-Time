import { clock, duration, stopwatch } from '../time/format.ts';
import type { View } from './model.ts';

/**
 * Stempeluhr (Entscheid aus dem Prototyp): Der Ring ist die Tagesachse ab dem ersten Kommen, mindestens 10 Stunden,
 * Striche alle 10 Minuten. Arbeit grün, über Soll violett, Pause grau, gesetzliche Pause schraffiert (künftige
 * blasser), Markierung beim voraussichtlichen Erreichen des Solls. Der Ring ist Schmuck; alle Angaben stehen als Text
 * in der Mitte und darunter.
 */
const RADIUS = 100;
const CENTER = 120;

function point(angle: number, radius: number): [string, string] {
    const rad = ((angle - 90) * Math.PI) / 180;

    return [
        (CENTER + radius * Math.cos(rad)).toFixed(2),
        (CENTER + radius * Math.sin(rad)).toFixed(2),
    ];
}

function Arc({
    from,
    until,
    className,
}: {
    from: number;
    until: number;
    className: string;
}) {
    if (until - from < 0.2) {
        return null;
    }
    const [x1, y1] = point(from, RADIUS);
    const [x2, y2] = point(Math.min(until, from + 359.9), RADIUS);

    return (
        <path
            className={`ring-segment ${className}`}
            d={`M${x1} ${y1}A${RADIUS} ${RADIUS} 0 ${until - from > 180 ? 1 : 0} 1 ${x2} ${y2}`}
        />
    );
}

export default function ClockRing({ view, now }: { view: View; now: number }) {
    const seconds = Math.floor(now / 1000);
    const start = view.result.segments[0]?.from ?? seconds;
    const end = Math.max(
        seconds,
        view.reachedAt ?? 0,
        ...view.legalBreaks.map((s) => s.until),
    );
    const hours = Math.max(10, Math.ceil((end - start) / 3600 + 0.25));
    const angle = (at: number): number =>
        Math.max(0, Math.min(360, ((at - start) / (hours * 3600)) * 360));
    const isBreak = view.state === 'break';
    const target = view.targetMinutes;
    const elapsed = Math.max(0, (now - (view.since ?? now)) / 1000);

    const arcs = view.result.segments.flatMap((segment, i) => {
        if (segment.type !== 'work') {
            return [{ ...segment, className: `is-${segment.type}` }];
        }
        const done = view.result.segments
            .slice(0, i)
            .filter((s) => s.type === 'work')
            .reduce((sum, s) => sum + s.until - s.from, 0);
        // ohne bekanntes Soll bleibt die Arbeit grün
        const limit =
            target === null
                ? Infinity
                : segment.from + Math.max(0, target * 60 - done);

        return [
            {
                from: segment.from,
                until: Math.min(segment.until, limit),
                className: 'is-work',
            },
            {
                from: Math.max(segment.from, limit),
                until: segment.until,
                className: 'is-over',
            },
        ];
    });
    const [nowX, nowY] = point(angle(seconds), RADIUS);
    const done = Math.round(view.result.workSeconds / 60);

    return (
        <section
            className="flex flex-col items-center gap-3"
            aria-label="Laufende Zeit, Gesamtzeit heute und Soll"
        >
            <div
                className={`clock-ring ${isBreak ? 'is-paused' : ''} ${view.isLegalBreakNow ? 'is-legal' : ''}`}
            >
                <svg viewBox="0 0 240 240" aria-hidden="true">
                    <defs>
                        <pattern
                            id="hatch"
                            patternUnits="userSpaceOnUse"
                            width="5"
                            height="5"
                            patternTransform="rotate(45)"
                        >
                            <rect
                                className="hatch-ground"
                                width="5"
                                height="5"
                            />
                            <line
                                className="hatch-line"
                                x1="0"
                                y1="0"
                                x2="0"
                                y2="5"
                            />
                        </pattern>
                    </defs>
                    {Array.from({ length: hours * 6 }, (_, i) => {
                        const at = (i * 360) / (hours * 6);
                        const [x1, y1] = point(at, i % 6 === 0 ? 82 : 85);
                        const [x2, y2] = point(at, 90);

                        return (
                            <line
                                key={i}
                                className={`ring-tick ${i % 6 === 0 ? 'is-hour' : ''}`}
                                {...{ x1, y1, x2, y2 }}
                            />
                        );
                    })}
                    <circle
                        className="ring-track"
                        cx="120"
                        cy="120"
                        r={RADIUS}
                    />
                    {arcs.map((arc, i) => (
                        <Arc
                            key={i}
                            from={angle(arc.from)}
                            until={angle(arc.until)}
                            className={arc.className}
                        />
                    ))}
                    {view.legalBreaks.map((s) => (
                        <Arc
                            key={s.from}
                            from={angle(Math.max(s.from, seconds))}
                            until={angle(s.until)}
                            className="is-legal_break is-future"
                        />
                    ))}
                    {view.reachedAt !== null ? (
                        <TargetMark angle={angle(view.reachedAt)} />
                    ) : null}
                    <circle className="ring-now" cx={nowX} cy={nowY} r="6" />
                    {/* Sekundenpunkt springt im Takt der Anzeige, ohne laufende Animation (Akku) */}
                    <g
                        className="ring-second"
                        transform={`rotate(${(Math.floor(elapsed) % 60) * 6} 120 120)`}
                    >
                        <circle cx="120" cy="34" r="3.5" />
                    </g>
                </svg>
                <div className="clock-ring-center">
                    <span className="clock-ring-label">
                        <span className="clock-ring-pulse" aria-hidden="true" />
                        {view.isLegalBreakNow
                            ? 'Gesetzliche Pause'
                            : `${isBreak ? 'Pause' : 'Eingestempelt'} seit ${clock(view.since ?? now)}`}
                    </span>
                    <span className="text-4xl font-bold tracking-tight tabular-nums">
                        {stopwatch(elapsed)}
                    </span>
                    <span
                        className="my-1 h-px w-2/5 bg-border"
                        aria-hidden="true"
                    />
                    <span className="text-xs text-muted-foreground">
                        Heute gesamt
                    </span>
                    <span className="text-xl font-semibold tabular-nums">
                        {stopwatch(view.result.workSeconds)}
                    </span>
                    <span className="max-w-48 text-xs text-muted-foreground">
                        {target === null
                            ? 'Soll folgt mit Verbindung'
                            : target === 0
                              ? 'Heute kein Soll'
                              : view.reachedAt === null
                                ? `Soll ${duration(target)}`
                                : done < target
                                  ? `Soll ${duration(target)}, noch ${duration(target - done)} bis ${clock(view.reachedAt * 1000)}`
                                  : `Soll ${duration(target)} erreicht um ${clock(view.reachedAt * 1000)}`}
                    </span>
                </div>
            </div>
            <ul
                className="flex flex-wrap justify-center gap-x-4 gap-y-1 text-xs text-muted-foreground"
                aria-label="Legende"
            >
                {[
                    ['is-work', 'Arbeitszeit'],
                    ['is-break', 'Pause'],
                    ['is-legal_break', 'Gesetzliche Pause'],
                    ['is-target', 'Soll erreicht'],
                ].map(([key, label]) => (
                    <li key={key} className="inline-flex items-center gap-1.5">
                        <span
                            className={`legend-color ${key}`}
                            aria-hidden="true"
                        />
                        {label}
                    </li>
                ))}
            </ul>
        </section>
    );
}

function TargetMark({ angle }: { angle: number }) {
    const [x1, y1] = point(angle, RADIUS - 12);
    const [x2, y2] = point(angle, RADIUS + 13);
    const [cx, cy] = point(angle, RADIUS + 15);

    return (
        <>
            <line className="ring-target" {...{ x1, y1, x2, y2 }} />
            <circle className="ring-target-flag" cx={cx} cy={cy} r="4" />
        </>
    );
}
