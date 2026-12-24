// EDX-UI:neue-version
import { NewVersionNotice } from '@eduksx/ui';
import { createRoot } from 'react-dom/client';

/**
 * Hinweis «Neue Version verfügbar» (EduKSX-UI DS30): eigener kleiner React-Baum über der Seite, damit Seitenwechsel ihn
 * nicht neu aufbauen. Vergleicht die geladene Version mit `/version.json` (docker/entrypoint.sh); lädt nie von selbst.
 */
export function mountNewVersionNotice(): void {
    const el = document.getElementById('neue-version');
    const meta = document.querySelector<HTMLMetaElement>(
        'meta[name="time-version"]',
    );
    if (!el || !meta?.content) {
        return;
    }
    createRoot(el).render(
        <NewVersionNotice
            current={{
                version: meta.content,
                stage: meta.dataset.stage || undefined,
                build: meta.dataset.build || undefined,
            }}
            url="/version.json"
            enabled={!import.meta.env.DEV}
        />,
    );
}
