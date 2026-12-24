import { Alert, Button } from '@eduksx/ui';
import { useState, useSyncExternalStore } from 'react';
import type { ComponentProps, ReactNode } from 'react';
import { answerWithPasskey, canUsePasskeys } from '@/lib/passkeys';

const never = (): (() => void) => () => {};

/** Kann dieser Browser Passkeys? Erst nach dem Laden bekannt. */
export const useCanUsePasskeys = (): boolean =>
    useSyncExternalStore(never, canUsePasskeys, () => false);

/** Passkey benutzen; ohne Unterstützung im Browser erscheint nichts. */
export default function PasskeyButton({
    path,
    onDone,
    variant,
    children,
}: {
    path: string;
    onDone: (data: { redirect: string } | null) => void;
    variant?: ComponentProps<typeof Button>['variant'];
    children: ReactNode;
}) {
    const isPossible = useCanUsePasskeys();
    const [isBusy, setIsBusy] = useState(false);
    const [error, setError] = useState('');
    const run = async (): Promise<void> => {
        setIsBusy(true);
        setError('');
        const result = await answerWithPasskey<{ redirect: string }>(path);
        if (result.ok) {
            onDone(result.data);
        } else {
            setError(result.detail);
        }
        setIsBusy(false);
    };

    return isPossible ? (
        <div className="flex flex-col gap-3">
            {error ? (
                <Alert variant="destructive" announce>
                    {error}
                </Alert>
            ) : null}
            <Button
                type="button"
                variant={variant}
                loading={isBusy}
                onClick={() => void run()}
            >
                {children}
            </Button>
        </div>
    ) : null;
}

/** Nach der Anmeldung die Seite ganz neu laden: neue Sitzung, neues Merkmal gegen fremde Anfragen. */
export const follow = (data: { redirect: string } | null): void =>
    window.location.assign(data?.redirect ?? '/stempeln');
