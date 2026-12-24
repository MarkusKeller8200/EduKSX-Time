import { batchBody, settle, syncPlan } from './model.ts';
import type { EntryResult, QueueEntry } from './model.ts';
import { isoSeconds } from '../time/format.ts';
import type { Status } from '../time/types.ts';
import { api } from '../lib/api.ts';
import type { ApiResult } from '../lib/api.ts';

/**
 * Speicher der Stempel-App in IndexedDB: letzter Stand vom Server und Warteschlange. Kein Name, keine E-Mail; nur die
 * eigenen Buchungen des heutigen Tags (DATENSCHUTZ › Stempel-App).
 */
const DATABASE = 'eduksx-time';
const QUEUE = 'queue';
const STATE = 'state';

let opening: Promise<IDBDatabase> | null = null;

function database(): Promise<IDBDatabase> {
    opening ??= new Promise((resolve, reject) => {
        const request = indexedDB.open(DATABASE, 1);
        request.onupgradeneeded = () => {
            request.result.createObjectStore(QUEUE, { keyPath: 'id' });
            request.result.createObjectStore(STATE);
        };
        request.onsuccess = () => {
            const db = request.result;
            db.onversionchange = () => db.close();
            resolve(db);
        };
        request.onerror = () => {
            opening = null;
            reject(request.error ?? new Error('IndexedDB'));
        };
    });

    return opening;
}

async function run<T>(
    store: string,
    mode: IDBTransactionMode,
    action: (store: IDBObjectStore) => IDBRequest<T>,
): Promise<T> {
    const db = await database();

    return new Promise((resolve, reject) => {
        const transaction = db.transaction(store, mode);
        const request = action(transaction.objectStore(store));
        // erst nach dem Abschluss gilt eine Buchung als gespeichert
        transaction.oncomplete = () => resolve(request.result);
        transaction.onerror = () =>
            reject(transaction.error ?? new Error('IndexedDB'));
        transaction.onabort = transaction.onerror;
    });
}

export const readQueue = (): Promise<QueueEntry[]> =>
    run(QUEUE, 'readonly', (s) => s.getAll() as IDBRequest<QueueEntry[]>);
export const putEntry = (entry: QueueEntry): Promise<unknown> =>
    run(QUEUE, 'readwrite', (s) => s.put(entry));
export const dropEntry = (id: string): Promise<unknown> =>
    run(QUEUE, 'readwrite', (s) => s.delete(id));
export const readStatus = (): Promise<Status | undefined> =>
    run(
        STATE,
        'readonly',
        (s) => s.get('status') as IDBRequest<Status | undefined>,
    );
export const writeStatus = (status: Status): Promise<unknown> =>
    run(STATE, 'readwrite', (s) => s.put(status, 'status'));
export const clearStatus = (): Promise<unknown> =>
    run(STATE, 'readwrite', (s) => s.delete('status'));

/** Browser bitten, den Speicher nicht von sich aus zu leeren. */
export const keepStorage = (): void => {
    void navigator.storage?.persist?.().catch(() => false);
};

export type SyncOutcome =
    | { type: 'ok'; status: Status; clockOffsetSeconds: number }
    | { type: 'offline' }
    | { type: 'signed_out' }
    | { type: 'error'; detail: string };

/**
 * Warteschlange senden und Stand holen. Nur ein Fenster sendet gleichzeitig (Web Locks); doppelt Gesendetes erkennt
 * der Server an der Kennung.
 */
export function synchronize(): Promise<SyncOutcome> {
    return navigator.locks
        ? (navigator.locks.request(
              'eduksx-time-sync',
              send,
          ) as Promise<SyncOutcome>)
        : send();
}

async function send(): Promise<SyncOutcome> {
    const started = Date.now();
    const response = await api<Status>('GET', 'me/status');
    if (!response.ok || !response.data) {
        if (response.status === 401) {
            // Abgemeldet oder getrennt: Der Tag darf nicht auf dem Gerät liegen bleiben, die Warteschlange schon
            await clearStatus();
        }

        return failed(response);
    }
    let status = response.data;
    const clockOffsetSeconds = Math.round(
        (Date.parse(status.server_time) - (started + Date.now()) / 2) / 1000,
    );
    for (const step of syncPlan(await readQueue(), status.account_key)) {
        let results: EntryResult[];
        if (step.type === 'backdate') {
            const [entry] = step.entries;
            const answer = await api<{ status: Status }>(
                'POST',
                'me/bookings/clock-out-backdate',
                { id: entry.id, booked_at: entry.booked_at },
            );
            if (!answer.ok && !isRefusal(answer)) {
                return failed(answer);
            }
            status = answer.data?.status ?? status;
            results = [
                answer.ok
                    ? { id: entry.id, result: 'created' }
                    : {
                          id: entry.id,
                          result: 'rejected',
                          detail: answer.detail,
                      },
            ];
        } else {
            const answer = await sendBatch(step.entries);
            if (!answer.ok || !answer.data) {
                return failed(answer);
            }
            status = answer.data.status;
            results = [...answer.data.bookings, ...answer.data.cancellations];
        }
        const now = new Map((await readQueue()).map((e) => [e.id, e]));
        for (const entry of step.entries) {
            const result = results.find((r) => r.id === entry.id);
            const rest = result
                ? settle(entry, now.get(entry.id), result)
                : null;
            if (rest) {
                await putEntry(rest);
            } else if (result) {
                await dropEntry(entry.id);
            }
        }
    }
    // Während des Sendens Zurückgenommenes gleich nachreichen
    const rest = syncPlan(await readQueue(), status.account_key);
    if (rest.length > 0 && rest[0].entries[0].type === 'cancellation') {
        const answer = await sendBatch(rest[0].entries);
        if (answer.ok && answer.data) {
            status = answer.data.status;
            for (const entry of rest[0].entries) {
                await dropEntry(entry.id);
            }
        }
    }
    await writeStatus(status);

    return { type: 'ok', status, clockOffsetSeconds };
}

type BatchAnswer = {
    bookings: EntryResult[];
    cancellations: EntryResult[];
    status: Status;
};

/** Eine einzelne, eben erst getippte Buchung geht direkt; alles andere als Sammelsendung (gilt als offline erfasst). */
async function sendBatch(
    entries: QueueEntry[],
): Promise<ApiResult<BatchAnswer>> {
    const [first] = entries;
    const now = Date.now();
    if (
        entries.length > 1 ||
        first.type !== 'booking' ||
        first.cancelled_at ||
        now - Date.parse(first.booked_at) > 30_000
    ) {
        return api<BatchAnswer>(
            'POST',
            'me/bookings/batch',
            batchBody(entries, now),
        );
    }
    const answer = await api<{ status: Status }>('POST', 'me/bookings', {
        id: first.id,
        booking_kind: first.booking_kind,
        booked_at: first.booked_at,
        booking_type_id: first.booking_type_id,
        sent_at: isoSeconds(now),
    });
    if (answer.ok && answer.data) {
        return {
            ...answer,
            data: {
                bookings: [{ id: first.id, result: 'created' }],
                cancellations: [],
                status: answer.data.status,
            },
        };
    }
    if (!isRefusal(answer)) {
        return { ...answer, data: null };
    }
    const current = await api<Status>('GET', 'me/status');

    return current.ok && current.data
        ? {
              ...current,
              data: {
                  bookings: [
                      {
                          id: first.id,
                          result: 'rejected',
                          detail: answer.detail,
                      },
                  ],
                  cancellations: [],
                  status: current.data,
              },
          }
        : { ...current, data: null };
}

/** Fachliche Ablehnung: nochmals senden hilft nicht. */
const isRefusal = (answer: ApiResult<unknown>): boolean =>
    [404, 409, 422].includes(answer.status);

function failed(answer: ApiResult<unknown>): SyncOutcome {
    if (answer.status === 0) {
        return { type: 'offline' };
    }

    return answer.status === 401
        ? { type: 'signed_out' }
        : { type: 'error', detail: answer.detail };
}
