import { useCallback, useEffect, useRef, useState } from 'react';
import { isoSeconds } from '../time/format.ts';
import type { BookingKind, Status } from '../time/types.ts';
import { allowedAfter } from '../time/calculate.ts';
import { undoEntry, undoUntil, uuid7, viewOf } from './model.ts';
import type { QueueEntry, View } from './model.ts';
import {
    dropEntry,
    keepStorage,
    putEntry,
    readQueue,
    readStatus,
    synchronize,
} from './store.ts';

const CHANNEL = 'eduksx-time';
/** Alle fünf Minuten nachfragen, z. B. ob am Computer gestempelt wurde */
const REFRESH_MS = 5 * 60_000;

export type Connection =
    | { state: 'loading' | 'ok' | 'offline' | 'signed_out' }
    | { state: 'error'; detail: string };

export type Stamping = {
    now: number;
    status: Status | null;
    view: View | null;
    connection: Connection;
    isSyncing: boolean;
    clockOffsetSeconds: number;
    /** Noch nicht übertragen (eigenes Konto) */
    waiting: QueueEntry[];
    rejected: QueueEntry[];
    /** Buchungen eines anderen Kontos auf diesem Gerät */
    foreign: QueueEntry[];
    undo: { booking: NonNullable<View['last']>; until: number } | null;
    storageError: boolean;
    book: (kind: BookingKind, typeId?: string) => Promise<boolean>;
    backdate: (at: number) => Promise<boolean>;
    undoLast: () => Promise<void>;
    dismiss: (entries: QueueEntry[]) => Promise<void>;
    refresh: () => void;
};

/**
 * Zustand der Stempel-App: zuerst speichern, dann anzeigen, dann senden. Jede Buchung steht so auf dem Gerät, bevor
 * die Taste reagiert, und geht auch bei Funkloch oder geschlossenem Fenster nicht verloren.
 */
export function useStamping(): Stamping {
    const [now, setNow] = useState(() => Date.now());
    const [status, setStatus] = useState<Status | null>(null);
    const [queue, setQueue] = useState<QueueEntry[]>([]);
    const [connection, setConnection] = useState<Connection>({
        state: 'loading',
    });
    const [isSyncing, setIsSyncing] = useState(false);
    const [clockOffsetSeconds, setClockOffset] = useState(0);
    const [storageError, setStorageError] = useState(false);
    const busy = useRef(false);
    const channel = useRef<BroadcastChannel | null>(null);

    const reload = useCallback(async (): Promise<void> => {
        const [stored, entries] = await Promise.all([
            readStatus(),
            readQueue(),
        ]);
        setStatus(stored ?? null);
        setQueue(entries);
    }, []);

    const refresh = useCallback(async (): Promise<void> => {
        setIsSyncing(true);
        try {
            const outcome = await synchronize();
            if (outcome.type === 'ok') {
                setClockOffset(outcome.clockOffsetSeconds);
                setConnection({ state: 'ok' });
            } else {
                setConnection(
                    outcome.type === 'error'
                        ? { state: 'error', detail: outcome.detail }
                        : { state: outcome.type },
                );
            }
            await reload();
            channel.current?.postMessage('changed');
        } catch {
            setStorageError(true);
        } finally {
            setIsSyncing(false);
        }
    }, [reload]);

    useEffect(() => {
        const timer = window.setInterval(() => setNow(Date.now()), 1000);

        return () => window.clearInterval(timer);
    }, []);

    useEffect(() => {
        const again = (): void => void refresh();
        const visible = (): void => {
            if (!document.hidden) {
                setNow(Date.now());
                again();
            }
        };
        const other =
            'BroadcastChannel' in window ? new BroadcastChannel(CHANNEL) : null;
        channel.current = other;
        if (other) {
            other.onmessage = () => void reload();
        }
        // erst der gespeicherte Stand, damit sofort gestempelt werden kann
        void reload()
            .catch(() => setStorageError(true))
            .finally(again);
        const timer = window.setInterval(visible, REFRESH_MS);
        window.addEventListener('online', again);
        window.addEventListener('offline', again);
        document.addEventListener('visibilitychange', visible);

        return () => {
            window.clearInterval(timer);
            window.removeEventListener('online', again);
            window.removeEventListener('offline', again);
            document.removeEventListener('visibilitychange', visible);
            other?.close();
        };
    }, [refresh, reload]);

    const save = async (entry: QueueEntry): Promise<boolean> => {
        try {
            await putEntry(entry);
        } catch {
            setStorageError(true);

            return false;
        }
        setQueue(await readQueue());
        setNow(Date.now());
        navigator.vibrate?.(30);
        keepStorage();
        void refresh();

        return true;
    };

    const view = status ? viewOf(status, queue, now) : null;
    const until = status && view ? undoUntil(status, view) : null;

    return {
        now,
        status,
        view,
        connection,
        isSyncing,
        clockOffsetSeconds,
        // ohne Stand (abgemeldet) zählt alles, was auf dem Gerät liegt
        waiting: queue.filter(
            (e) =>
                (!status || e.account_key === status.account_key) &&
                !e.rejected,
        ),
        rejected: queue.filter(
            (e) => e.account_key === status?.account_key && e.rejected,
        ),
        foreign: status
            ? queue.filter((e) => e.account_key !== status.account_key)
            : [],
        undo:
            view?.last && until !== null && until > now
                ? { booking: view.last, until }
                : null,
        storageError,
        book: async (kind, typeId) => {
            // Doppeltipp: Der zweite Tipp trifft auf den schon geänderten Ablauf
            if (busy.current || !status) {
                return false;
            }
            busy.current = true;
            try {
                const at = Date.now();
                const current = viewOf(status, await readQueue(), at);
                if (
                    current.state === 'forgotten' ||
                    !allowedAfter(current.last?.kind ?? null).includes(kind)
                ) {
                    return false;
                }

                return await save({
                    id: uuid7(at),
                    account_key: status.account_key,
                    type: 'booking',
                    booking_kind: kind,
                    booked_at: isoSeconds(at),
                    booking_type_id:
                        kind === 'clock_in'
                            ? (typeId ?? null)
                            : (current.last?.typeId ?? null),
                    cancelled_at: null,
                    rejected: null,
                });
            } finally {
                busy.current = false;
            }
        },
        backdate: async (at) =>
            status !== null &&
            save({
                id: uuid7(Date.now()),
                account_key: status.account_key,
                type: 'backdate',
                booking_kind: 'clock_out',
                booked_at: isoSeconds(at),
                booking_type_id: null,
                cancelled_at: null,
                rejected: null,
            }),
        undoLast: async () => {
            if (status && view?.last) {
                await save(
                    undoEntry(
                        await readQueue(),
                        view.last,
                        status.account_key,
                        Date.now(),
                    ),
                );
            }
        },
        dismiss: async (entries) => {
            for (const entry of entries) {
                await dropEntry(entry.id);
            }
            setQueue(await readQueue());
        },
        refresh: () => void refresh(),
    };
}
