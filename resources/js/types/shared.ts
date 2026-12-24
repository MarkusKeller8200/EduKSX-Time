import type { AppFooterProps } from '@eduksx/ui';

/** Gemeinsame Angaben aller Seiten (App\Http\Middleware\HandleInertiaRequests). */
export type SharedProps = {
    name: string;
    auth: {
        user: { id: string; name: string };
        can: Record<string, boolean>;
        /** Dialog vor heiklen Aktionen bietet den Passkey an */
        hasPasskey: boolean;
    } | null;
    flash: { status: string | null };
    footer: Omit<AppFooterProps, 'widthClassName' | 'className'>;
    /** Erfundene Testdaten (time:demo) */
    demo: boolean;
    shell: {
        organization: string;
        roleLabel: string;
        /** Offene Entscheide im Team */
        openDecisions: number;
    } | null;
};
