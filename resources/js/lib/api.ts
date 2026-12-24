/** Merkmal gegen fremde Anfragen für Wege ausserhalb der API (Laravel, Cookie `XSRF-TOKEN`). */
const csrfToken = (): string =>
    decodeURIComponent(
        /(?:^|; )XSRF-TOKEN=([^;]*)/.exec(document.cookie)?.[1] ?? '',
    );

/**
 * Anfragen an die eigene API (`/api/v1`) oder mit führendem Schrägstrich an einen eigenen Weg mit JSON-Antwort (Passkeys):
 * gleiche Herkunft, Kopfzeile gegen fremde Seiten (RequireAppRequest), Fehler als RFC 9457. Wirft nie: Ohne Verbindung ist `status` 0.
 */
export type ApiResult<T> = {
    ok: boolean;
    status: number;
    data: T | null;
    /** Meldung für die Person */
    detail: string;
    code: string | null;
    /** Meldung je Feld */
    errors: Record<string, string>;
};

type Problem = {
    detail?: string;
    code?: string;
    errors?: Record<string, string[]>;
};

export async function api<T>(
    method: 'GET' | 'POST' | 'PUT' | 'DELETE',
    path: string,
    body?: unknown,
    etag?: string,
): Promise<ApiResult<T>> {
    let response: Response;
    try {
        response = await fetch(
            path.startsWith('/') ? path : `/api/v1/${path}`,
            {
                method,
                credentials: 'same-origin',
                cache: 'no-store',
                signal: AbortSignal.timeout(20_000),
                headers: {
                    Accept: 'application/json',
                    'X-EduKSX-App': 'time',
                    ...(path.startsWith('/')
                        ? { 'X-XSRF-TOKEN': csrfToken() }
                        : {}),
                    ...(body === undefined
                        ? {}
                        : { 'Content-Type': 'application/json' }),
                    ...(etag ? { 'If-Match': etag } : {}),
                },
                ...(body === undefined ? {} : { body: JSON.stringify(body) }),
            },
        );
    } catch {
        return failure(0, 'Keine Verbindung. Bitte später nochmals versuchen.');
    }
    const data: unknown = await response.json().catch(() => null);
    if (response.ok) {
        return {
            ok: true,
            status: response.status,
            data: data as T,
            detail: '',
            code: null,
            errors: {},
        };
    }
    const problem = (data ?? {}) as Problem;

    return {
        ...failure(response.status, message(response.status, problem)),
        code: problem.code ?? null,
        errors: Object.fromEntries(
            Object.entries(problem.errors ?? {}).map(([field, texts]) => [
                field,
                texts[0],
            ]),
        ),
    };
}

const failure = (status: number, detail: string): ApiResult<never> => ({
    ok: false,
    status,
    data: null,
    detail,
    code: null,
    errors: {},
});

function message(status: number, problem: Problem): string {
    switch (status) {
        case 401:
            return 'Die Anmeldung ist abgelaufen. Bitte neu anmelden.';
        case 419:
            return 'Die Seite ist abgelaufen. Bitte neu laden.';
        case 412:
            return 'Jemand hat den Eintrag inzwischen geändert. Bitte die Seite neu laden.';
        case 429:
            return 'Zu viele Anfragen. Bitte einen Moment warten.';
        default:
            return status >= 500 || !problem.detail
                ? 'Das hat nicht geklappt. Bitte nochmals versuchen.'
                : problem.detail;
    }
}

/** Stand eines Objekts für `If-Match` (wie EduKSX\Core\Http\ETag::forModel). */
export const etagOf = (object: { id: string; lock_version: number }): string =>
    `"${object.id}.${object.lock_version}"`;
