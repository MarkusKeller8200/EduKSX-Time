# Datenschutz – EduKSX-Time

Arbeitsgrundlage für den Datenschutz in diesem Projekt (aus der Start-Checkliste des GitHub-Blueprints). Sie hält
fest, was zu klären ist – sie ist **keine Aussage, dass das Projekt datenschutzkonform ist**. Jeder Punkt startet mit
Status **OFFEN** und wird erst nach Klärung durch Projektverantwortliche:r auf **BESCHLOSSEN** gesetzt (mit Datum und
Quelle bzw. Entscheid).

| Grundlage         | Wert                    |
| ----------------- | ----------------------- |
| Daten             | besonders schützenswert |
| Schutzbedarf      | vertraulich             |
| Anwendbares Recht | IDG (Kanton Zürich)     |

Werte ändern: `[datenschutz]` in `.github/blueprint.toml`.

> **DSFA bzw. Vorabkontrolle:** Wegen besonders schützenswerter Daten ist zu klären, ob eine Datenschutz-Folgenabschätzung bzw. Vorabkontrolle nötig ist – dazu gibt es das Issue «Datenschutz: DSFA bzw. Vorabkontrolle klären».

## 1. Datenfluss

**Status: OFFEN**

Vorschlag aus der Umsetzung vom 24.12.2026, zu bestätigen durch Projektverantwortliche:r. Zweck ist nur die Erfassung der
Arbeitszeit, nicht die Überwachung von Leistung oder Verhalten.

| Quelle | Daten | Ablage | Empfänger | Status |
| --- | --- | --- | --- | --- |
| Mitarbeitende | Buchungen, Abwesenheiten (nur Art, nie Diagnose), Anträge, Jahresarbeitszeit | Datenbank der Schule | vorgesetzte Person ab Beginn der Zuordnung | Im Test |
| Schulverwaltung | Arbeitsmodell, Ferienguthaben, Saldovortrag, Zuordnung | Datenbank der Schule | betroffene Person | Im Test |
| Anwendung | Monatssummen | Datenbank, CSV auf Abruf | Schulverwaltung (Lohn) | Im Test |
| Schulverwaltung | Arbeitsorte der Schule: Name, Ort, Umkreis (keine Personendaten) | Datenbank der Schule | alle Mitarbeitenden | Im Test |
| Gerät (freiwillig) | Position: wird nur im Gerät mit den Arbeitsorten verglichen und verworfen; gespeichert bleiben Arbeitsort und Zeitpunkt der letzten Ankunft bzw. des Verlassens | Speicher des Browsers | – | Im Test |
| Gerät (freiwillig) | Push-Adresse (verschlüsselt), Beginn und Dauer der Mittagspause | Datenbank der Schule | Push-Dienst des Browsers, siehe Kapitel 4 | Im Test |
| Alle Konten (Pflicht, sobald eingeschaltet) | Passkey: Bezeichnung, öffentlicher Schlüssel, Tag der Einrichtung und der letzten Nutzung; keine biometrischen Daten, kein Gerätemodell | Datenbank der Schule | nur die eigene Person; die Administration sieht nur, ob ein Passkey oder ein Code besteht, und laufende Ausnahmen ohne Grund | Im Test |
| Gerät | heutiger Tag, noch nicht übertragene Buchungen, ohne Namen | Speicher des Browsers | – | Im Test |

Das [Verzeichnis der Bearbeitungen](DATENSCHUTZ-VERZEICHNIS.md) und die
[Folgenabschätzung](DATENSCHUTZ-FOLGENABSCHAETZUNG.md) liegen als Entwurf vor. Offen: Hosting (Ort, Anbieter).

## 2. Aufbewahrung und Löschung

**Status: OFFEN**

`time:loeschfristen` läuft täglich, der letzte Lauf steht unter «System». Die Fristen sind Vorgaben und **ZU PRÜFEN**.

| Datenart | Frist | Status |
| --- | --- | --- |
| Buchungen, Abwesenheiten, Korrekturen, Monate | 60 Monate (`TIME_RETENTION_MONTHS`), danach bleibt nur der Saldo | Im Test |
| Konten Ausgetretener, beendete Arbeitsmodelle und Zuordnungen | sobald keine Zeiten mehr aufbewahrt werden | Im Test |
| Passkeys | bis zum Entfernen, zum Zurücksetzen oder zur Löschung des Kontos | Im Test |
| Eingriffe der Administration in einen Zugang | 7 Tage, so lange gilt die Vier-Augen-Sperre | Im Test |
| Vorgänge zum Zurücksetzen des zweiten Faktors | 30 Tage nach dem Abschluss; Link und Code nur als Prüfwert und nur bis dahin | Im Test |
| Anträge auf die Rolle «Administration» | bis zum Entscheid, höchstens 7 Tage und bis zum nächsten täglichen Löschlauf | Im Test |
| CSV-Datei mit Saldo und Ferien | wird nur gelesen, nie gespeichert | Im Test |
| Gerätesitzungen | enden nach 90 Tagen ohne Benutzung, spätestens nach 12 Monaten; 30 Tage später gelöscht | Im Test |
| Push-Adresse und Mittagszeit | bis zum Ausschalten, zum Trennen des Geräts oder zum Austritt; nach Ablauf der Gerätesitzung beim nächsten täglichen Löschlauf | Im Test |
| Ankunft bzw. Verlassen auf dem Gerät | nur das letzte Ereignis; gelöscht beim Ausschalten, nach dem Abmelden beim nächsten Öffnen mit Verbindung | Im Test |
| Meldungen zu Konten und Notfallkonten in der Warteschlange | bis zum Versand; gescheiterte 30 Tage | Im Test |
| Ereignisse (Outbox) | 30 Tage | Im Test |
| Sicherungen vor dem Start (nur SQLite) | 30 Tage | Im Test |
| Sicherungen des Servers | durch den Betrieb festzulegen | Offen |

## 3. Zugriffskonzept

**Status: OFFEN**

Rechte stehen in [ROLLEN-RECHTE.md](ROLLEN-RECHTE.md) und werden bei jedem Aufruf auf dem Server geprüft.

| Punkt | Umsetzung | Status |
| --- | --- | --- |
| Anmeldung | Passkey, oder Passwort mit zweitem Faktor für alle Rollen ausser Mitarbeitende | Im Test |
| Zugang zurücksetzen | Link per Mail an die Person und Code persönlich, bei erhöhten Rechten mit zweiter Person und mit Angabe, wie die Anfrage geprüft ist; ohne Mailserver ein persönlicher Link, der nur mit dem Passwort wirkt. Bis zum neuen Faktor öffnet das Passwort allein nichts. Dieselbe Person setzt innert 7 Tagen nicht beides zurück, neue Administrator:innen warten 24 Stunden. Konten, die nie einen zweiten Faktor hatten, schützt das nicht (Folgenabschätzung R3) | Im Test |
| Geänderte E-Mail | Links gehen an die bisherige E-Mail, bis die Person oder eine andere Person der Administration die neue bestätigt. Danach wird die bisherige gelöscht | Im Test |
| Administration erteilen | Eine Person beantragt, eine andere bestätigt; die begünstigte Person hat den zweiten Faktor schon eingerichtet. Ohne zweite Person nur auf dem Server | Im Test |
| Heikle Schritte | erneute Bestätigung (Konten, Zuordnungen, Impressum) | Im Test |
| Einsicht in Monate des Teams, Exporte | im Sicherheitsprotokoll | Im Test |
| Notfallkonten | zwei Konten ohne Person, nur auf dem Server geändert; sehen nur den Betriebsstand, keine Zeiten und Personen. Anmeldungen gehen an zwei Funktionsadressen | Im Test |
| Passkey-Pflicht (#30) | alle Konten nach 30 Tagen, erhöhte Rechte nach 7; Schalter unter «System» | Im Test |
| OIDC der Schule (G-05) | – | Offen |

## 4. Drittanbieter und KI-Dienste

**Status: OFFEN**

Ohne Zutun der Person sendet die Anwendung nichts an Dritte und lädt nichts von fremden Servern. Diese Dienste kommen erst
durch die Person dazu:

| Dienst | Wann | Was er erfährt | Status |
| --- | --- | --- | --- |
| Push-Dienst des Browsers (Apple, Google, Mozilla; Server auch im Ausland) | Person schaltet «Auch bei geschlossener App» ein | Adresse des Geräts, Zeitpunkt, Herkunft vom Server der Schule. Der Inhalt ist verschlüsselt und nennt nur Beginn oder Ende der Mittagspause, ohne Namen und Zeiten. Der Hinweis kommt nur bei eingestempelten Personen; sein Eintreffen lässt also auf Arbeit schliessen | Im Test |
| Anbieter des Geräts (z. B. Apple, Google, Microsoft) | Person richtet einen Passkey ein, den das Gerät abgleicht | Passkey und Anmeldename (E-Mail). Der Austausch läuft zwischen Gerät und Anbieter, nicht über die Schule. Ein Sicherheitsschlüssel vermeidet ihn | Im Test |
| Mailserver der Schule | Änderung am Zugang einer Person, wenn eingerichtet | E-Mail der Person, Art der Änderung, beim Zurücksetzen ein Link, der ohne Code oder Passwort nichts öffnet; an die Funktionsadresse nur die Kennung des Vorgangs. Keine Namen, keine handelnde Person | Im Test |
| Mailserver der Schule | Änderung oder Anmeldung eines Notfallkontos, wenn eingerichtet | zwei Funktionsadressen, Ereignis, Zeitpunkt, Adresse der Installation und «Notfallkonto 1» bzw. «2»; keine Namen | Im Test |
| swisstopo (Bund, `wmts.geo.admin.ch`) | Schulverwaltung klickt auf «Karte laden» | IP-Adresse und Kartenausschnitt | Im Test |

Die Bekanntgabe ins Ausland über die Push-Dienste ist durch die Schule zu prüfen (ZU PRÜFEN). KI-Dienste nutzt die Anwendung
nicht. KI kam nur beim Programmieren zum Einsatz, mit erfundenen Daten. Offen: Vertrag mit dem Betreiber des Servers (G-03).

## 5. Backups und Wiederherstellung

**Status: OFFEN**

Ablauf in [DEPLOY.md](DEPLOY.md). Offen: Ort, Verschlüsselung, Aufbewahrung und eine getestete Wiederherstellung (G-14).

## 6. Rechte der betroffenen Personen

**Status: OFFEN**

Auskunft: Export der eigenen Daten unter «Konto». Berichtigung: Korrekturantrag oder Schulverwaltung. Löschung: nach Frist.
Information: Seite «Datenschutz» in der Anwendung. Offen: Besprechung mit den Mitarbeitenden (TIM-P-03).

## Entscheide

| Datum | Punkt | Entscheid | Quelle |
| ----- | ----- | --------- | ------ |
| 2026-12-24 | Mittagshinweise bei geschlossener App | Ja, per Push mit neutralem Text | Markus Keller, Kachel; #26 |
| 2026-12-24 | Standort | Nur auf dem Gerät auswerten, bei offener App; native App später (#29) | Markus Keller, Antwort im Chat; #27 |
| 2026-12-28 | Gerätesitzung | Höchstens 12 Monate, danach neu anmelden; 90 Tage ohne Benutzung gelten weiter | Projektverantwortliche:r, Kachel; #32 |
