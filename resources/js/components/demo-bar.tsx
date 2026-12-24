import { usePage } from '@inertiajs/react';
import { Banner } from '@eduksx/ui';
import type { SharedProps } from '@/types/shared';

export default function DemoBar() {
    return usePage<SharedProps>().props.demo ? (
        <Banner variant="warning">
            Demo mit erfundenen Personen und Buchungen. Bitte keine echten
            Angaben eingeben.
        </Banner>
    ) : null;
}
