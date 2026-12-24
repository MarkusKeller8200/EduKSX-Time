import { router } from '@inertiajs/react';
import { Alert, Button, Dialog, Field, Input, useToast } from '@eduksx/ui';
import { createContext, use, useRef, useState } from 'react';
import type { FormEvent, ReactNode } from 'react';
import { api } from '@/lib/api';
import type { ApiResult } from '@/lib/api';

type Method = 'POST' | 'PUT' | 'DELETE';
type Send = <T>(
    method: Method,
    path: string,
    body?: unknown,
    etag?: string,
) => Promise<ApiResult<T>>;

const SendContext = createContext<Send>((...args) => api(...args));

/**
 * Ändernde Anfragen der Seiten. Verlangt die API eine frische Bestätigung (423 `step_up_required`), fragt ein Dialog
 * nach dem Code der Authenticator-App und wiederholt die Anfrage danach einmal.
 */
export function ActionProvider({ children }: { children: ReactNode }) {
    const [isOpen, setIsOpen] = useState(false);
    const [code, setCode] = useState('');
    const [error, setError] = useState('');
    const [isBusy, setIsBusy] = useState(false);
    const answer = useRef<((confirmed: boolean) => void) | null>(null);

    const settle = (confirmed: boolean): void => {
        setIsOpen(false);
        answer.current?.(confirmed);
        answer.current = null;
    };
    const send: Send = async <T,>(
        ...args: [Method, string, unknown?, string?]
    ): Promise<ApiResult<T>> => {
        const result = await api<T>(...args);
        if (result.code !== 'step_up_required') {
            return result;
        }
        setCode('');
        setError('');
        setIsOpen(true);
        const isConfirmed = await new Promise<boolean>((resolve) => {
            answer.current = resolve;
        });

        return isConfirmed
            ? api<T>(...args)
            : { ...result, detail: 'Nicht bestätigt, nichts geändert.' };
    };
    const confirm = async (event: FormEvent): Promise<void> => {
        event.preventDefault();
        setIsBusy(true);
        const result = await api('POST', 'me/step-up', { code });
        setIsBusy(false);
        if (result.ok) {
            settle(true);
        } else {
            setError(result.errors.code ?? result.detail);
        }
    };

    return (
        <SendContext value={send}>
            {children}
            <Dialog
                open={isOpen}
                onOpenChange={(open) => (open ? undefined : settle(false))}
                title="Bitte kurz bestätigen"
                description="Diese Änderung betrifft Konten. Geben Sie den aktuellen Code Ihrer Authenticator-App ein."
                size="sm"
            >
                <form
                    onSubmit={(event) => void confirm(event)}
                    className="flex flex-col gap-4"
                >
                    <Field label="Code" error={error || undefined} required>
                        <Input
                            inputMode="numeric"
                            autoComplete="one-time-code"
                            value={code}
                            onChange={(e) => setCode(e.target.value)}
                        />
                    </Field>
                    <Button type="submit" loading={isBusy}>
                        Bestätigen
                    </Button>
                </form>
            </Dialog>
        </SendContext>
    );
}

export type Action = {
    isBusy: boolean;
    /** Meldung je Feld */
    errors: Record<string, string>;
    /** Meldung ohne Feld */
    error: string;
    reset: () => void;
    /** Senden, Erfolg melden, Seite auffrischen; liefert die Daten oder null */
    run: <T = unknown>(
        method: Method,
        path: string,
        options?: {
            body?: unknown;
            etag?: string;
            done?: string;
        },
    ) => Promise<{ data: T | null } | null>;
};

export function useAction(): Action {
    const send = use(SendContext);
    const { toast } = useToast();
    const [state, setState] = useState<{
        isBusy: boolean;
        errors: Record<string, string>;
        error: string;
    }>({ isBusy: false, errors: {}, error: '' });

    return {
        ...state,
        reset: () => setState({ isBusy: false, errors: {}, error: '' }),
        run: async <T,>(
            method: Method,
            path: string,
            {
                body,
                etag,
                done,
            }: { body?: unknown; etag?: string; done?: string } = {},
        ) => {
            setState({ isBusy: true, errors: {}, error: '' });
            const result = await send<T>(method, path, body, etag);
            if (!result.ok) {
                setState({
                    isBusy: false,
                    errors: result.errors,
                    error: result.detail,
                });

                return null;
            }
            setState({ isBusy: false, errors: {}, error: '' });
            if (done) {
                toast({ title: done, variant: 'success' });
            }
            router.reload();

            return { data: result.data };
        },
    };
}

/** Meldung einer fehlgeschlagenen Aktion; Fehler an Feldern stehen dort. */
export function ActionError({ action }: { action: Action }) {
    return action.error ? (
        <Alert variant="destructive" announce>
            {action.error}
        </Alert>
    ) : null;
}
