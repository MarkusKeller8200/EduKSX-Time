import { StrictMode } from 'react';
import { createRoot } from 'react-dom/client';
import { followSystemColorScheme } from './lib/color-scheme.ts';
import StampingApp from './stamping/app.tsx';

/**
 * Eigener Einstieg der Stempel-App: klein, ohne Inertia und ohne Personendaten im HTML, damit ihn der Service Worker
 * (resources/js/service-worker.js) auf dem Gerät halten darf.
 */
const root = document.getElementById('stempeln');
if (root) {
    createRoot(root).render(
        <StrictMode>
            <StampingApp
                info={{
                    version: root.dataset.version ?? '',
                    stage: root.dataset.stage ?? 'dev',
                    build: root.dataset.build || null,
                }}
            />
        </StrictMode>,
    );
}
followSystemColorScheme();
if ('serviceWorker' in navigator && import.meta.env.PROD) {
    void navigator.serviceWorker.register('/service-worker.js');
}
