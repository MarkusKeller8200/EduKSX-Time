import InfoLayout, { InfoSection } from '@/layouts/info-layout';

/** Bildschirmfotos aus der Demo mit erfundenen Personen: node scripts/hilfe-bilder.mjs */
function Shot({
    name,
    alt,
    isPhone = false,
}: {
    name: string;
    alt: string;
    isPhone?: boolean;
}) {
    return (
        <img
            src={`/bilder/hilfe/${name}.webp`}
            alt={alt}
            width={isPhone ? 390 : 1200}
            height={isPhone ? 844 : 750}
            loading="lazy"
            className={`h-auto rounded-lg border border-border ${isPhone ? 'w-64' : 'w-full'}`}
        />
    );
}

/** Hilfe in Einfacher Sprache, nach Aufgabe gegliedert (W5). */
export default function Help() {
    return (
        <InfoLayout
            title="Hilfe"
            lead="So arbeiten Sie mit EduKSX-Time. Die Bilder zeigen erfundene Personen."
        >
            <nav aria-label="Inhalt dieser Seite">
                <ul className="flex flex-wrap gap-x-5 gap-y-2 underline underline-offset-4">
                    {[
                        ['stempeln', 'Stempeln'],
                        ['handy', 'Auf dem Handy einrichten'],
                        ['fehler', 'Etwas vergessen'],
                        ['abwesend', 'Abwesend'],
                        ['monat', 'Monat abschliessen'],
                        ['lehrpersonen', 'Lehrpersonen'],
                        ['vorgesetzte', 'Vorgesetzte'],
                        ['verwaltung', 'Schulverwaltung'],
                        ['administration', 'Administration'],
                        ['probleme', 'Wenn etwas nicht klappt'],
                    ].map(([id, label]) => (
                        <li key={id}>
                            <a href={`#${id}`}>{label}</a>
                        </li>
                    ))}
                </ul>
            </nav>
            <InfoSection id="stempeln" title="Stempeln">
                <ol>
                    <li>
                        Öffnen Sie <a href="/stempeln">Stempeln</a>.
                    </li>
                    <li>
                        Wählen Sie, wo Sie arbeiten. Tippen Sie auf «Kommen».
                    </li>
                    <li>Machen Sie Pause? Tippen Sie auf «Pause».</li>
                    <li>Am Feierabend tippen Sie auf «Gehen».</li>
                </ol>
                <p>
                    Der Ring zeigt Ihren Tag: Grün ist Arbeit, Grau ist Pause.
                    Die Markierung zeigt, wann Ihr Soll erreicht ist. Falsch
                    getippt? Kurz danach geht «Rückgängig».
                </p>
                <p>
                    Nach einer gewissen Arbeitszeit verlangt das Gesetz eine
                    Pause. Haben Sie keine gestempelt, zieht EduKSX-Time sie ab.
                    Gestempelte Pausen zählen dafür mit.
                </p>
                <Shot
                    name="stempeln"
                    isPhone
                    alt="Stempel-App: Ring mit laufender Arbeitszeit, darunter die Tasten Pause und Gehen"
                />
            </InfoSection>
            <InfoSection id="handy" title="Auf dem Handy einrichten">
                <ol>
                    <li>Öffnen Sie EduKSX-Time im Browser des Handys.</li>
                    <li>
                        Tippen Sie auf «Gerät verbinden» und melden Sie sich an.
                    </li>
                    <li>
                        Android: Tippen Sie auf «App installieren». iPhone:
                        Tippen Sie auf «Teilen», dann auf «Zum Home-Bildschirm».
                    </li>
                </ol>
                <p>
                    Danach geht Stempeln ohne Anmeldung und ohne Internet. Bei
                    «nicht übertragen» wartet eine Buchung noch auf dem Handy.
                    Handy verloren? Trennen Sie es unter{' '}
                    <a href="/konto">Konto</a>.
                </p>
                <p>
                    Ohne Passwort anmelden? Richten Sie unter{' '}
                    <a href="/konto">Konto</a> einen Passkey ein. Danach genügen
                    PIN, Finger oder Gesicht. Bitte nicht auf einem gemeinsam
                    genutzten Computer. Bewahren Sie die Wiederherstellungscodes
                    sicher auf.
                </p>
                <p>
                    Verlangt Ihre Schule einen Passkey, zeigt EduKSX-Time nach
                    dem Anmelden die Frist: 30 Tage, mit erhöhten Rechten 7.
                    Danach führt das Passwort nur noch zum Einrichten, und auch
                    ein verbundenes Handy stempelt erst wieder mit Passkey.
                    Ihren ersten Passkey richten Sie nach dem Anmelden mit
                    Passwort und einem Link per Mail oder Ihrem Einmalcode ein,
                    nicht unter «Konto». Geht das noch nicht, bitten Sie die
                    Administration um eine befristete Ausnahme. 90 Tage nach der
                    Frist wird ein Konto ohne Passkey gesperrt.
                </p>
                <p>
                    Hell oder dunkel? Wählen Sie oben rechts Sonne, Mond oder
                    «Wie System». Die Wahl gilt auf allen Seiten in diesem
                    Browser.
                </p>
            </InfoSection>
            <InfoSection id="mittag" title="An die Mittagspause erinnern">
                <ol>
                    <li>
                        Öffnen Sie <a href="/stempeln#mehr">Mehr</a> und
                        schalten Sie die Hinweise zur Mittagspause ein.
                    </li>
                    <li>Wählen Sie Beginn und Dauer.</li>
                    <li>
                        Tippen Sie auf «Hinweis testen» und erlauben Sie
                        Benachrichtigungen.
                    </li>
                </ol>
                <p>
                    Der Hinweis kommt, solange EduKSX-Time offen ist. Soll er
                    auch sonst kommen, verbinden Sie das Gerät und schalten Sie
                    «Auch bei geschlossener App» ein. Auf dem iPhone muss
                    EduKSX-Time dafür auf dem Home-Bildschirm sein. Mit Edge
                    geht es nicht. Stempeln müssen Sie selbst.
                </p>
            </InfoSection>
            <InfoSection id="arbeitsort" title="Am Arbeitsort erinnern lassen">
                <ol>
                    <li>
                        Öffnen Sie <a href="/stempeln#mehr">Mehr</a> und
                        schalten Sie «Ankunft und Verlassen des Arbeitsorts
                        erkennen» ein.
                    </li>
                    <li>Erlauben Sie den Standort und Benachrichtigungen.</li>
                    <li>
                        Wählen Sie, ob die App Sie erinnert oder die Zeit selbst
                        startet, und wie viele Minuten nach der Ankunft.
                    </li>
                </ol>
                <p>
                    Es geht nur, solange EduKSX-Time offen ist. War die App zu,
                    vergleicht sie beim nächsten Öffnen. Ihr Standort bleibt auf
                    dem Gerät. Fehlt die Einstellung, hat die Schule noch keine
                    Arbeitsorte erfasst.
                </p>
            </InfoSection>
            <InfoSection id="fehler" title="Etwas vergessen">
                <p>
                    «Gehen» vergessen: Beim nächsten Öffnen fragt EduKSX-Time,
                    wann Sie gegangen sind. Für alles andere öffnen Sie{' '}
                    <a href="/korrekturen">Korrekturen</a>. Wählen Sie den Tag
                    und tragen Sie ein, wie er war. Die Änderung gilt, sobald
                    Ihre vorgesetzte Person sie bestätigt.
                </p>
            </InfoSection>
            <InfoSection id="abwesend" title="Abwesend">
                <p>
                    Unter <a href="/abwesenheiten">Abwesenheiten und Ferien</a>{' '}
                    tippen Sie auf «Abwesenheit erfassen». Ferien muss Ihre
                    vorgesetzte Person bewilligen. Krankheit gilt sofort.
                    Schreiben Sie nie eine Diagnose auf.
                </p>
                <Shot
                    name="abwesenheiten"
                    alt="Seite Abwesenheiten mit Ferienguthaben und einer Liste von Abwesenheiten mit Status"
                />
            </InfoSection>
            <InfoSection id="monat" title="Monat abschliessen">
                <ol>
                    <li>
                        Öffnen Sie nach Monatsende <a href="/monat">Monat</a>{' '}
                        und gehen Sie zum letzten Monat.
                    </li>
                    <li>Fehlt eine Buchung? Korrigieren Sie zuerst den Tag.</li>
                    <li>Tippen Sie auf «Monat einreichen».</li>
                </ol>
                <p>
                    Danach ist der Monat gesperrt. Gibt ihn Ihre vorgesetzte
                    Person zurück, sehen Sie den Grund und reichen ihn nochmals
                    ein.
                </p>
                <Shot
                    name="monat"
                    alt="Seite Monat mit Ist, Soll, Saldo und der Liste der Tage"
                />
            </InfoSection>
            <InfoSection id="lehrpersonen" title="Lehrpersonen">
                <p>
                    Für Lehrpersonen zählt das ganze Schuljahr. Unter{' '}
                    <a href="/jahr">Jahresarbeitszeit</a> erfassen Sie, wie
                    lange Sie an einem Tag gearbeitet haben und in welchem
                    Bereich: Unterricht, Schule, Zusammenarbeit oder
                    Weiterbildung.
                </p>
            </InfoSection>
            <InfoSection id="vorgesetzte" title="Vorgesetzte">
                <p>
                    <a href="/team">Mein Team</a> zeigt oben, was auf Sie
                    wartet: Abwesenheiten, Korrekturen und eingereichte Monate.
                    Beim Ablehnen oder Zurückgeben schreiben Sie einen kurzen
                    Grund. Die Person liest ihn.
                </p>
                <Shot
                    name="team"
                    alt="Seite Mein Team mit offenen Anträgen und der Übersicht der nächsten zwei Wochen"
                />
            </InfoSection>
            <InfoSection id="verwaltung" title="Schulverwaltung">
                <ul>
                    <li>
                        <a href="/verwaltung/personen">Personen</a>: Pensum,
                        Arbeitstage, vorgesetzte Person, Ferien und
                        Saldovortrag. Ändert ein Pensum, erfassen Sie ein neues
                        Arbeitsmodell ab dem Stichtag.
                    </li>
                    <li>
                        <a href="/verwaltung/kalender">
                            Feiertage und Schulferien
                        </a>
                        : Die Feiertage des Kantons Zürich trägt ein Knopf ein.
                    </li>
                    <li>
                        <a href="/verwaltung/regeln">Regeln</a>: Soll je Tag und
                        gesetzliche Pause, immer mit einem Datum.
                    </li>
                    <li>
                        <a href="/verwaltung/monate">Monatsabschlüsse</a>: Stand
                        und Summen aller Personen, auch als Datei für die
                        Lohnbuchhaltung.
                    </li>
                </ul>
                <Shot
                    name="person"
                    alt="Seite einer Person in der Verwaltung mit Arbeitsmodell, vorgesetzter Person und Ferien"
                />
            </InfoSection>
            <InfoSection id="administration" title="Administration">
                <p>
                    Unter <a href="/admin/benutzer">Konten</a> legen Sie Konten
                    an und senden der Person den Link zum Passwort. Unter{' '}
                    <a href="/admin/system">System</a> tragen Sie das Impressum
                    ein und schalten die Passkey-Pflicht ein oder aus.
                </p>
                <p>
                    Ändern Sie die E-Mail eines benutzten Kontos, gehen Links
                    weiter an die bisherige. Die Person bestätigt die neue unter
                    «Konto», sonst tut es eine andere Person der Administration
                    unter «Konten».
                </p>
                <p>
                    Kann jemand noch keinen Passkey einrichten, erteilen Sie
                    unter «Konten» eine Ausnahme von höchstens 90 Tagen. Haben
                    Sie bei einem neuen Konto die E-Mail korrigiert, braucht die
                    Person nach dem Setzen des Passworts «2FA zurücksetzen» und
                    den Code von Ihnen.
                </p>
            </InfoSection>
            <InfoSection id="probleme" title="Wenn etwas nicht klappt">
                <ul>
                    <li>
                        «nicht übertragen» bleibt stehen: Prüfen Sie die
                        Verbindung und tippen Sie oben auf die Meldung.
                    </li>
                    <li>
                        «Dieses Gerät ist nicht mehr verbunden»: Melden Sie sich
                        neu an. Ihre Buchungen auf dem Gerät gehen nicht
                        verloren.
                    </li>
                    <li>
                        Passwort vergessen: Die Administration Ihrer Schule gibt
                        Ihnen einen neuen Link.
                    </li>
                    <li>
                        Gerät mit dem Passkey verloren: Mit einem
                        Wiederherstellungscode richten Sie unter{' '}
                        <a href="/anmelden/passkey-verloren">
                            Passkey verloren
                        </a>{' '}
                        einen neuen ein, solange die Schule Passkeys verlangt.
                        Sonst melden Sie sich mit Passwort und Code an. Den
                        alten Passkey entfernen Sie unter{' '}
                        <a href="/konto">Konto</a>. Fehlen auch die Codes, setzt
                        die Administration Ihren Zugang zurück.
                    </li>
                    <li>
                        Das Soll stimmt nicht: Melden Sie sich bei der
                        Schulverwaltung.
                    </li>
                </ul>
            </InfoSection>
        </InfoLayout>
    );
}
