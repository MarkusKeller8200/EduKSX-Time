/*
 * Service Worker der Stempel-App (TIM-F-07). Hält nur die Hülle `/stempeln` mit ihren Dateien auf dem Gerät: kein
 * Name, keine Buchungen. Alles andere geht unverändert ans Netz. scripts/service-worker.mjs setzt FILES und VERSION
 * beim Bauen ein und schreibt public/service-worker.js.
 */
const FILES = /*FILES*/ [];
const CACHE = 'eduksx-time-/*VERSION*/';
const SHELL = '/stempeln';
const NETWORK_WAIT_MS = 3000;

self.addEventListener('install', (event) => {
    event.waitUntil(
        caches
            .open(CACHE)
            .then((cache) =>
                cache.addAll(
                    [SHELL, ...FILES].map(
                        (url) => new Request(url, { cache: 'reload' }),
                    ),
                ),
            )
            .then(() => self.skipWaiting()),
    );
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches
            .keys()
            .then((keys) =>
                Promise.all(
                    keys
                        .filter(
                            (key) =>
                                key.startsWith('eduksx-time-') && key !== CACHE,
                        )
                        .map((key) => caches.delete(key)),
                ),
            )
            .then(() => self.clients.claim()),
    );
});

self.addEventListener('fetch', (event) => {
    const { request } = event;
    const url = new URL(request.url);
    if (request.method !== 'GET' || url.origin !== self.location.origin) {
        return;
    }
    if (request.mode === 'navigate' && url.pathname === SHELL) {
        event.respondWith(shell(request));
    } else if (FILES.includes(url.pathname)) {
        event.respondWith(
            caches.match(url.pathname).then((hit) => hit ?? fetch(request)),
        );
    }
});

/** Tipp auf eine Benachrichtigung: offene App nach vorne holen, sonst öffnen. */
self.addEventListener('notificationclick', (event) => {
    event.notification.close();
    event.waitUntil(
        self.clients
            .matchAll({ type: 'window', includeUncontrolled: true })
            .then((windows) => {
                const open = windows.find(
                    (client) => new URL(client.url).pathname === SHELL,
                );

                return open ? open.focus() : self.clients.openWindow(SHELL);
            }),
    );
});

/** Online die aktuelle Hülle, sonst (oder nach drei Sekunden) die gespeicherte. */
async function shell(request) {
    const cached = await caches.match(SHELL);
    const wait = new AbortController();
    const timer = setTimeout(() => cached && wait.abort(), NETWORK_WAIT_MS);
    try {
        const response = await fetch(request, { signal: wait.signal });

        return response.ok || !cached ? response : cached;
    } catch (error) {
        if (cached) {
            return cached;
        }
        throw error;
    } finally {
        clearTimeout(timer);
    }
}
