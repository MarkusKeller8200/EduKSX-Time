import { Button } from '@eduksx/ui';
import type { ReactNode } from 'react';
import { addMonths, monthName } from '@/time/format';

/** Monat wechseln; auf dem Handy steht der Monat zwischen den beiden Tasten, der Rest darunter. */
export default function MonthNav({
    month,
    last,
    first,
    onChange,
    children,
}: {
    month: string;
    last: string;
    first?: string;
    onChange: (month: string) => void;
    children?: ReactNode;
}) {
    const previous = addMonths(month, -1);
    const next = addMonths(month, 1);

    return (
        <div className="flex flex-wrap items-center gap-3">
            <div className="flex w-full items-center justify-between gap-3 sm:w-auto">
                <Button
                    variant="outline"
                    disabled={first !== undefined && month <= first}
                    aria-label={`Zurück zu ${monthName(previous)}`}
                    onClick={() => onChange(previous)}
                >
                    <span aria-hidden="true">‹</span> Zurück
                </Button>
                <h2 className="text-center text-lg font-semibold sm:min-w-40">
                    {monthName(month)}
                </h2>
                <Button
                    variant="outline"
                    disabled={month >= last}
                    aria-label={`Weiter zu ${monthName(next)}`}
                    onClick={() => onChange(next)}
                >
                    Weiter <span aria-hidden="true">›</span>
                </Button>
            </div>
            {children}
        </div>
    );
}
