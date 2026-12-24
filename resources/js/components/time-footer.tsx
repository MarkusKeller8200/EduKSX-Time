import { usePage } from '@inertiajs/react';
import { AppFooter, viewWidthClass } from '@eduksx/ui';
import type { ViewWidth } from '@eduksx/ui';
import type { SharedProps } from '@/types/shared';

/** Fusszeile aller Seiten: `AppFooter` aus @eduksx/ui mit den Pflichtlinks (KONZEPT-MODULVORLAGE W1 bis W13). */
export default function TimeFooter({
    view = 'optimized',
    align,
}: {
    view?: ViewWidth;
    align?: string;
}) {
    const { footer } = usePage<SharedProps>().props;

    return (
        <AppFooter
            {...footer}
            stage={STAGES[footer.stage ?? 'dev'] ?? 'stabil'}
            sourceLicense="AGPL-3.0"
            widthClassName={viewWidthClass(view)}
            alignClassName={align}
        />
    );
}

export const STAGES: Record<string, string | undefined> = {
    dev: 'DEV',
    beta: 'Beta',
    rc: 'RC',
};
