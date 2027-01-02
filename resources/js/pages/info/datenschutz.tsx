import InfoLayout, { InfoSection } from '@/layouts/info-layout';

type Imprint = Record<
    'operator' | 'address' | 'contact' | 'privacy_contact',
    string | null
>;
type Props = {
    imprint: Imprint;
    retentionMonths: number;
    deviceDays: number;
    deviceMonths: number;
};

/** Datenschutzerklärung der Instanz (W6). Ändert mit jeder Funktion, die Personendaten anders bearbeitet. */
export default function Privacy({
    imprint,
    retentionMonths,
    deviceDays,
    deviceMonths,
}: Props) {
    return (
        <InfoLayout
            title="Datenschutz"
            lead="Was EduKSX-Time über Sie speichert, wozu, wie lange und wer es sieht."
        >
            <InfoSection id="stelle" title="Wer ist verantwortlich?">
                <p>
                    {imprint.operator
                        ? `Verantwortlich ist ${imprint.operator}.`
                        : 'Verantwortlich ist die Schule, die EduKSX-Time betreibt. Ihre Angaben fehlen noch im Impressum.'}{' '}
                    {imprint.privacy_contact
                        ? `Fragen zum Datenschutz: ${imprint.privacy_contact}.`
                        : 'Fragen richten Sie bitte an die Schulverwaltung.'}
                </p>
            </InfoSection>
            <InfoSection id="zweck" title="Wozu?">
                <p>
                    EduKSX-Time erfasst die Arbeitszeit, damit Zeitsaldo, Ferien
                    und Abwesenheiten stimmen und die gesetzlichen Vorgaben zur
                    Arbeitszeit eingehalten werden. Die Daten dienen nicht dazu,
                    Leistung oder Verhalten zu überwachen. Es gibt keine
                    Ranglisten und keine Auswertung einzelner Personen für
                    andere Zwecke.
                </p>
            </InfoSection>
            <InfoSection id="daten" title="Welche Daten?">
                <ul>
                    <li>
                        Konto: Name, E-Mail, Rolle, Tag der letzten Anmeldung.
                        Das Passwort liegt nur als Prüfwert vor. Ändert sich
                        etwas an Ihrem Zugang, erhalten Sie eine Mail, wenn die
                        Schule ihren Mailserver eingerichtet hat. Ändert die
                        Administration Ihre E-Mail, bleibt die bisherige
                        gespeichert, bis die neue bestätigt ist: Links gehen so
                        lange dorthin.
                    </li>
                    <li>
                        Wenn Sie einen Passkey einrichten: Ihre Bezeichnung, der
                        öffentliche Schlüssel, der Tag der Einrichtung und der
                        letzten Nutzung. Den Tag der Nutzung sehen nur Sie. PIN,
                        Fingerabdruck und Gesicht bleiben auf Ihrem Gerät, die
                        Schule erhält sie nie. Gleicht Ihr Gerät Passkeys ab,
                        liegt der Passkey samt Ihrer E-Mail-Adresse auch beim
                        Anbieter des Geräts, zum Beispiel Apple, Google oder
                        Microsoft. Ein Sicherheitsschlüssel der Schule vermeidet
                        das.
                    </li>
                    <li>
                        Die Schule kann Passkeys für alle verlangen, damit ein
                        gestohlenes Passwort allein nichts öffnet. Dann bleiben
                        30 Tage zum Einrichten, mit erhöhten Rechten 7. Wer 90
                        Tage nach der Frist keinen hat, dessen Konto wird
                        gesperrt. Die Administration sieht, ob ein Passkey
                        besteht, und kann eine befristete Ausnahme erteilen;
                        gespeichert wird nur deren Dauer und wer sie erteilt
                        hat, nie ein Grund. Ein privates Gerät ist nicht nötig.
                        Links zum Einrichten gelten 60 Minuten, die
                        Wiederherstellungscodes liegen nur als Prüfwert vor.
                    </li>
                    <li>
                        Arbeitsmodell: Pensum, Funktion, Arbeitstage,
                        vorgesetzte Person.
                    </li>
                    <li>
                        Buchungen: Art und Zeitpunkt, ob nachgetragen oder ohne
                        Verbindung erfasst. Kein Standort, keine Fotos, keine
                        IP-Adresse bei der Buchung.
                    </li>
                    <li>
                        Nur wenn Sie Mittagshinweise bei geschlossener App
                        einschalten: die Push-Adresse Ihres Geräts,
                        verschlüsselt, dazu Beginn und Dauer Ihrer Mittagspause.
                    </li>
                    <li>
                        Abwesenheiten: Art und Dauer. Bei Krankheit und Unfall
                        nie eine Diagnose, es gibt dafür bewusst kein Feld.
                    </li>
                    <li>
                        Monatsabschlüsse, Korrekturanträge, Ferienanspruch,
                        Saldovorträge und bei Lehrpersonen die
                        Jahresarbeitszeit.
                    </li>
                    <li>
                        Verbundene Geräte: der Name, den Sie dem Gerät geben,
                        und der Tag der letzten Benutzung.
                    </li>
                </ul>
            </InfoSection>
            <InfoSection id="einsicht" title="Wer sieht was?">
                <ul>
                    <li>Sie sehen alle Ihre eigenen Daten.</li>
                    <li>
                        Ihre vorgesetzte Person sieht Ihre Tage, Abwesenheiten
                        und Anträge ab dem Monat, seit dem sie zuständig ist.
                        Jede Einsicht in einen Monat wird protokolliert.
                    </li>
                    <li>
                        Die Schulverwaltung pflegt Arbeitsmodelle und
                        Ferienansprüche und sieht die Summen der Monate, nicht
                        die einzelnen Tage.
                    </li>
                    <li>
                        Die Administration verwaltet Konten und sieht das
                        Sicherheitsprotokoll.
                    </li>
                </ul>
                <p>
                    Ihre Zeiten gehen an niemanden ausserhalb der Schule.
                    Exporte für die Lohnbuchhaltung lädt die Schulverwaltung
                    selbst herunter; auch das wird protokolliert.
                </p>
                <p>
                    Eine Ausnahme schalten Sie selbst ein: Mittagshinweise bei
                    geschlossener App stellt der Hersteller Ihres Browsers zu,
                    also Apple, Google oder Mozilla, auch über Server im
                    Ausland. Er erfährt, dass Ihr Gerät einen Hinweis dieser
                    Schule erhält und wann. Der Inhalt ist verschlüsselt und
                    nennt weder Ihren Namen noch Ihre Zeiten. Der Hinweis kommt
                    aber nur, wenn Sie eingestempelt sind. Der Hersteller und
                    wer auf Ihr Handy schaut, können daraus schliessen, dass Sie
                    arbeiten.
                </p>
            </InfoSection>
            <InfoSection id="dauer" title="Wie lange?">
                <ul>
                    <li>
                        Arbeitszeiten, Abwesenheiten und Monatsabschlüsse:{' '}
                        {retentionMonths} Monate. Danach löscht EduKSX-Time sie
                        und behält nur den Saldo.
                    </li>
                    <li>
                        Konten Ausgetretener: gelöscht, sobald keine Zeiten mehr
                        aufbewahrt werden.
                    </li>
                    <li>
                        Verbundene Geräte: Ohne Benutzung endet die Verbindung
                        nach {deviceDays} Tagen, sonst spätestens nach{' '}
                        {deviceMonths} Monaten. Dann melden Sie sich neu an.
                    </li>
                    <li>
                        Mittagshinweise bei geschlossener App: bis Sie sie
                        ausschalten, das Gerät trennen oder die Verbindung
                        endet.
                    </li>
                </ul>
            </InfoSection>
            <InfoSection id="geraet" title="Was liegt auf meinem Gerät?">
                <p>
                    Die Stempel-App hält Ihre Buchungen von heute und noch nicht
                    übertragene Buchungen auf dem Gerät, ohne Ihren Namen und
                    ohne den Grund einer Abwesenheit. Melden Sie sich ab oder
                    trennen Sie das Gerät, löscht die App den Tag beim nächsten
                    Öffnen mit Verbindung. Dazu kommen Einstellungen zur
                    Darstellung. Zwei Cookies sind technisch nötig: eines für
                    die Anmeldung, eines für das verbundene Gerät. EduKSX-Time
                    misst keine Besuche und lädt für Sie nichts von fremden
                    Servern. Nur wer Arbeitsorte erfasst, kann dafür eine Karte
                    von swisstopo laden.
                </p>
            </InfoSection>
            <InfoSection id="standort" title="Und mein Standort?">
                <p>
                    EduKSX-Time fragt nur danach, wenn Sie die Hinweise am
                    Arbeitsort einschalten. Die Stempel-App vergleicht Ihren
                    Standort auf dem Gerät mit den Arbeitsorten der Schule und
                    verwirft ihn. Er geht nie an die Schule. Auf dem Gerät
                    bleibt nur, an welchem Arbeitsort Sie zuletzt waren und seit
                    wann. Schalten Sie die Hinweise aus, ist auch das gelöscht.
                    Nach dem Abmelden geschieht das beim nächsten Öffnen mit
                    Verbindung. Startet die App Ihre Zeit selbst, entsteht eine
                    gewöhnliche Buchung ohne Hinweis auf den Standort. Ihre Zeit
                    entspricht dann ungefähr Ihrer Ankunft. Nur wer als
                    Schulverwaltung einen Arbeitsort erfasst, kann dafür den
                    eigenen Standort als Ort der Schule speichern.
                </p>
            </InfoSection>
            <InfoSection id="rechte" title="Ihre Rechte">
                <p>
                    Es gilt das Gesetz über die Information und den Datenschutz
                    des Kantons Zürich (IDG). Ihre Zeiten, Anträge und
                    Abwesenheiten laden Sie unter <a href="/konto">Konto</a>{' '}
                    selbst herunter. Wer Einsicht genommen hat, steht im
                    Sicherheitsprotokoll; Auskunft gibt die Administration.
                    Falsches berichtigen Sie mit einer{' '}
                    <a href="/korrekturen">Korrektur</a> oder über die
                    Schulverwaltung. Aufsicht hat die Datenschutzbeauftragte des
                    Kantons Zürich.
                </p>
            </InfoSection>
        </InfoLayout>
    );
}
