import InfoLayout, { InfoSection } from '@/layouts/info-layout';

const REPOSITORY = 'https://github.com/MarkusKeller8200/EduKSX-Time';

/** Entwicklerhinweise (W3), öffentlich: Aufbau, Einstieg, Schnittstelle. */
export default function Developers() {
    return (
        <InfoLayout
            title="Für Entwickler"
            lead="Aufbau, Einstieg und Schnittstelle von EduKSX-Time."
        >
            <InfoSection id="aufbau" title="Aufbau">
                <ul>
                    <li>
                        Laravel mit <code>eduksx/core</code>, React über Inertia
                        mit <code>@eduksx/ui</code>, PostgreSQL oder SQLite
                    </li>
                    <li>
                        Die Stempel-App unter <code>/stempeln</code> ist ein
                        eigener, kleiner Einstieg mit Service Worker und
                        Warteschlange in IndexedDB.
                    </li>
                    <li>
                        Die Tagesberechnung gibt es zweimal, in PHP und in
                        TypeScript. Dieselben Testfälle prüfen beide.
                    </li>
                </ul>
            </InfoSection>
            <InfoSection id="api" title="Schnittstelle">
                <ul>
                    <li>
                        <a href="/api/docs">Interaktive Beschreibung</a> aller
                        Wege unter <code>/api/v1</code>
                    </li>
                    <li>
                        <a href="/openapi/time-v1.json">
                            OpenAPI 3.1 als Datei
                        </a>
                    </li>
                    <li>
                        <a href="/api/postman.json" download>
                            Sammlung für Postman
                        </a>
                    </li>
                </ul>
                <p>
                    Heute ist die Schnittstelle für die eigene Oberfläche
                    gedacht und braucht eine angemeldete Person. Zugänge für
                    andere Module folgen mit EduKSX-Ident. Fehler kommen als RFC
                    9457, ändernde Anfragen brauchen die Kopfzeile{' '}
                    <code>X-EduKSX-App: time</code> und beim Ändern{' '}
                    <code>If-Match</code>.
                </p>
            </InfoSection>
            <InfoSection id="ereignis" title="Ereignis">
                <p>
                    Beim Einreichen, Visieren und Zurückgeben eines Monats
                    entsteht <code>time.month_closing.changed</code> mit Kennung
                    und Status, ohne Zeiten und ohne Namen.
                </p>
            </InfoSection>
            <InfoSection id="einstieg" title="Einstieg">
                <ul>
                    <li>
                        <a href={REPOSITORY}>Quellcode und Anleitung</a>
                    </li>
                    <li>
                        <a
                            href={`${REPOSITORY}/blob/main/docs/KONZEPT-TIME.md`}
                        >
                            Konzept
                        </a>
                    </li>
                    <li>
                        Sicherheitslücken bitte{' '}
                        <a href={`${REPOSITORY}/security`}>
                            vertraulich melden
                        </a>
                        , nie als öffentliches Issue.
                    </li>
                </ul>
            </InfoSection>
        </InfoLayout>
    );
}
