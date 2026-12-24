import InfoLayout, { InfoSection } from '@/layouts/info-layout';

/** KI-Hinweise (W4): Was darf in einen KI-Dienst, was nicht. */
export default function Ai() {
    return (
        <InfoLayout
            title="KI-Hinweise"
            lead="EduKSX-Time selbst arbeitet ohne künstliche Intelligenz. Kein Entscheid fällt automatisch, ausser der Rechnung von Zeiten nach festen Regeln."
        >
            <InfoSection id="nicht" title="Nicht in einen KI-Dienst geben">
                <ul>
                    <li>Namen, E-Mail-Adressen und Buchungen</li>
                    <li>
                        Abwesenheiten, besonders Krankheit und Unfall, auch ohne
                        Namen
                    </li>
                    <li>
                        heruntergeladene Dateien wie «Meine Daten» oder die
                        Monatssummen
                    </li>
                    <li>Bildschirmfotos mit echten Angaben</li>
                </ul>
                <p>
                    Arbeitszeiten sind Personendaten. Ein öffentlicher KI-Dienst
                    kann sie speichern und weiterverwenden.
                </p>
            </InfoSection>
            <InfoSection id="ja" title="Das geht gut">
                <ul>
                    <li>
                        allgemeine Fragen, z. B. «Wie berechne ich ein Pensum
                        von 60 Prozent auf drei Tage?»
                    </li>
                    <li>Texte dieser Hilfe erklären oder übersetzen lassen</li>
                    <li>
                        die <a href="/api/docs">API-Beschreibung</a> einem
                        Werkzeug geben, das eine Anbindung schreibt
                    </li>
                </ul>
                <p>
                    Bitte prüfen Sie Antworten zu Recht und Lohn immer mit der
                    Personalabteilung.
                </p>
            </InfoSection>
            <InfoSection id="entwicklung" title="KI in der Entwicklung">
                <p>
                    Teile des Programms entstanden mit Hilfe von KI-Werkzeugen
                    und mit erfundenen Testdaten. Menschen prüfen jede Änderung,
                    bevor sie in Betrieb geht.
                </p>
            </InfoSection>
        </InfoLayout>
    );
}
