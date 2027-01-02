# Konzept: EduKSX-Time – Zeiterfassung

Stand: 2026-12-24 · Modulschlüssel `time` · Status: **ENTWURF**, umgesetzt und im Test · Verantwortlich: Markus Keller

**Verbindlichkeit** (nach [KONZEPT-VORLAGE](https://github.com/MarkusKeller8200/EduKSX-Architektur/blob/main/docs/KONZEPT-VORLAGE.md)): **BESCHLOSSEN** = Vorgabe von Markus Keller mit Datum,
**EMPFOHLEN** = Vorschlag, **OFFEN** = vor der Umsetzung zu entscheiden, **ZU PRÜFEN** = Recht, Technik, Lizenz oder Kosten klären.
Der **Status** nennt den Stand der Arbeit: Offen, In Arbeit, Im Test, Erledigt. Ein Konzept ist keine Freigabe: Umgesetzt wird
erst, was als Issue mit `_1 bereit` oder ausdrücklich im Chat freigegeben ist.

## 1. Ziel

Mitarbeitende erfassen ihre Arbeitszeit einfach mit dem Handy. Die App lässt sich installieren, funktioniert offline und zeigt
Soll, Ist und Saldo. In späteren Schritten folgen Abwesenheiten, Korrekturen, Monatsübersicht mit Ferien und der Monatsabschluss
mit Visum. EduKSX-Time kann Zeiten auch aus einem externen System übernehmen.

**Nichtziele:** keine Lohnabrechnung, keine Einsatz- und Pensenplanung (→ `staffing` im Repo EduKSX-Staffing), kein Stundenplan
(→ `timetable`), keine Überwachung von Standort, Gerät oder Leistung.

## 2. Ablauf

1. **Kommen:** Buchungsart wählen (Arbeitszeit oder Homeoffice), grosse Taste antippen.
2. **Eingestempelt:** Die Uhr zeigt den laufenden Block und die Gesamtzeit heute. Der Ring ist eine Tagesachse ab dem ersten
   Kommen (mindestens 10 Stunden) mit Soll-Marke und «noch h:mm · bis hh:mm».
3. **Pause:** Die Uhr steht still, die Taste wird bernsteinfarben und zeigt eine Kaffeetasse («Pause beenden – weiterarbeiten»).
4. **Gehen:** Der Tag erscheint mit Zeiten, Ist und Saldo im Verlauf (Woche und letzte 14 Tage).

Jeder Zustand hat Farbe, Symbol und Text: Kommen grün (Tür, Pfeil hinein), Pause bernstein, Gehen rot (Tür, Pfeil nach links).
Die letzte Buchung lässt sich 2 Minuten lang zurücknehmen; ein vergessenes Gehen wird nachgetragen und so gekennzeichnet.

```text
aus ──Kommen──► ein ──Pause──► pause ──Pause beenden──► ein ──Gehen──► aus
                 └── offene Buchung am Vortag ──► vergessen ──Gehen nachtragen──► aus
```

### Schritte der Umsetzung

| Schritt | Inhalt | Anforderungen | Issue | Status |
| --- | --- | --- | --- | --- |
| 1 | Stempeln, Tagesübersicht, Verlauf, offline, installierbar, Arbeitsmodell | TIM-F-01 bis 10 | #10 | Im Test |
| 2 | Abwesenheiten, Korrekturen, Feiertage, Monatsübersicht mit Saldo und Ferien | TIM-F-11 bis 13, 15 | #11 | Im Test |
| 3 | Monat einreichen, Visum, Teamübersicht | TIM-F-14, 16 | #12 | Im Test |
| 4 | Lehrpersonen mit Jahresarbeitszeit nach Berufsauftrag | TIM-F-17 | #13 | Im Test |

## 3. Entscheide

| Nr. | Frage | Entscheid | Verbindlichkeit | Status |
| --- | --- | --- | --- | --- |
| TI1 | Womit beginnen? | installierbare Mobil-App zum Ein- und Ausstempeln, der Rest folgt später | BESCHLOSSEN 17.11.2026 | Erledigt 🟢 |
| TI2 | Gesetzliche Pause | nach 5 Stunden Arbeit 30 Minuten, zählt nicht als Arbeitszeit; alle gestempelten Pausen des Tages, auch spätere und die laufende, reduzieren sie, ab 30 Minuten entfällt sie | BESCHLOSSEN 17.11.2026; Abgleich mit dem Personalrecht ZU PRÜFEN | Im Test |
| TI3 | Für wen? | stufenweise: zuerst Verwaltung, Betreuung und Assistenzen, später Lehrpersonen mit Jahresarbeitszeit nach Berufsauftrag | BESCHLOSSEN 24.12.2026 (Kachel) | Erledigt 🟢 |
| TI4 | Sitzung auf dem Handy | lange, widerrufbare Gerätesitzung nur fürs Stempeln und den heutigen Tag; alles andere nach AN5 (8 Stunden, höchstens 12). Sie endet nach 90 Tagen ohne Benutzung, spätestens nach 12 Monaten. Ausnahme zu AN5 nach AN19 | BESCHLOSSEN 24.12.2026, Höchstdauer 28.12.2026 (Kacheln) | Im Test |
| TI5 | Stempeln per NFC-Tag | Einfacher Tag: Die Adresse auf dem Tag öffnet die Stempel-App mit «Kommen» oder «Gehen» zum Bestätigen. Er beweist keine Anwesenheit und enthält keine Kennung | BESCHLOSSEN 24.12.2026 (Kachel) | Im Test |
| TI6 | Buchungshistorie aus der bisherigen Zeiterfassung | nur Saldovortrag und Ferienguthaben zum Stichtag, als CSV für alle Personen mit Vorschau; keine alten Buchungen | BESCHLOSSEN 24.12.2026 (Kachel) | Im Test |
| TI7 | Wer ist «vorgesetzt»? | Zuordnung je Person mit Beginn und Ende, gepflegt von der Schulverwaltung | BESCHLOSSEN 24.12.2026 (Kachel) | Im Test |

## 4. Abgleich mit EduKSX-Architektur

Die Architektur wurde nach dem Prototyp weiterentwickelt. Diese Punkte sind im Konzept bereits angepasst:

| Stand im Prototyp | Gilt für dieses Konzept | Grundlage | Status |
| --- | --- | --- | --- |
| Zielgruppe Lehrpersonen offen | stufenweise nach TI3 | Kachel 24.12.2026 | Erledigt 🟢 |
| Langlebige Sitzung für die ganze App (TIM-NF-06) | nur fürs Stempeln nach TI4 | Kachel 24.12.2026 | Erledigt 🟢 |
| Pensum aus «EduKSX-Staffing» | Modul `staffing` im Repo EduKSX-Staffing (Modulregister, ersetzt den Stand vom 24.12.2026) | EduKSX-Architektur#421, 28.12.2026 | Erledigt 🟢 |
| Feiertage und Ferien aus Core | Ferien und unterrichtsfreie Tage aus `planner`, Schuljahr aus `connect` | #112, #115 | Erledigt 🟢 |
| Anmeldung nur über EduKSX-Ident, keine lokalen Konten | Lokales Login ist Standard in jedem Modul, Erwachsene mit Passkey (AN1, AN13); vor dem Echtbetrieb OIDC mit dem Mandanten der Schule (AN12); Ident ist ein weiterer Anbieter | [KONZEPT-ANMELDUNG](https://github.com/MarkusKeller8200/EduKSX-Architektur/blob/main/docs/KONZEPT-ANMELDUNG.md) | Erledigt 🟢 |
| Personen, Organisation und Schuljahre aus EduKSX-Core | `core` ist nur eine Bibliothek ohne Daten. Personen, Klassen und Schuljahr führt `connect`, Konten und Rollen `ident`. Bis `connect` produktiv ist, darf ein eigenständiges Modul Stammdaten befristet selbst führen, mit `platform_id` | [MODULE-UEBERSICHT](https://github.com/MarkusKeller8200/EduKSX-Architektur/blob/main/docs/MODULE-UEBERSICHT.md), #135 | Erledigt 🟢 |
| PostgreSQL 16, DB-Standard 1.3, API-Standard 1.2 | PHP 8.5, Laravel 13, Inertia/React/TypeScript, Node 26, PostgreSQL 18; DB-Standard 1.6 und API-Standard 1.4 (Stand 20.12.2026). SQL und OpenAPI des Prototyps sind vor der Übernahme daran anzugleichen | [KONZEPT-STACK](https://github.com/MarkusKeller8200/EduKSX-Architektur/blob/main/docs/KONZEPT-STACK.md) | Erledigt 🟢 |
| Eigene Oberflächen-Bausteine des Prototyps | Bausteine und Farben aus `@eduksx/ui` (DS32, DS34) | [KONZEPT-DESIGN](https://github.com/MarkusKeller8200/EduKSX-Architektur/blob/main/docs/KONZEPT-DESIGN.md) | Erledigt 🟢 |

## 5. Anforderungen

### 5.1 Fachlich

| ID | Anforderung | Priorität | Herkunft im Prototyp | Status |
| --- | --- | --- | --- | --- |
| TIM-F-01 | Stempeln mit grossen Tasten: Kommen → Pause / Gehen → Pause beenden; Buchungsart vor dem Kommen (Arbeitszeit, Homeoffice). | MUSS | Stempeln | Im Test |
| TIM-F-02 | Status mit laufender Zeit (Block seit Kommen/Pausenende, Gesamtzeit heute), Tagesliste der Buchungen. | MUSS | Startseite, Uhr | Im Test |
| TIM-F-03 | Soll = Pensum × 8:24 je Arbeitstag (Regel je Mandant), Ist, Saldo heute; Soll-Markierung «noch h:mm · bis hh:mm». | MUSS | Uhr als Tagesachse | Im Test |
| TIM-F-04 | Gesetzliche Pause: nach 5 h Arbeit 30 Min., zählt nicht als Arbeitszeit; gestempelte Pausen des Tages reduzieren sie, ab 30 Min. entfällt sie. | MUSS (BESCHLOSSEN 2026-11-17, Abgleich Personalrecht ZU PRÜFEN) | Gesetzliche Pause | Im Test |
| TIM-F-05 | Letzte Buchung 2 Min. lang rückgängig (Storno, nicht löschen). | MUSS | Rückgängig | Im Test |
| TIM-F-06 | Vergessenes Gehen nachtragen (Kennzeichen «nachgetragen»); Hinweis bei offener Buchung eines früheren Tags. | MUSS | Gehen nachtragen | Im Test |
| TIM-F-07 | Offline stempeln; Buchungen werden mit Verbindung übertragen, Kennzeichen je Buchung; keine Doppelbuchungen. | MUSS | Offline | Im Test |
| TIM-F-08 | Verlauf: Woche und letzte 14 Tage mit Zeiten, Ist und Saldo. | MUSS | Verlauf | Im Test |
| TIM-F-09 | Installierbar (Manifest, Icons, Hinweis iPhone), hell/dunkel, «Bewegung reduzieren» beachtet. | MUSS | PWA | Im Test |
| TIM-F-10 | Arbeitsmodell je Person (Pensum, Arbeitstage, abweichendes Tagessoll), übernommen aus dem freigegebenen Pensum aus dem Modul `staffing` (Repo EduKSX-Staffing). | MUSS | Person, Pensum | In Arbeit |
| TIM-F-11 | Abwesenheiten (Ferien, Krankheit, Unfall, Weiterbildung, Militär, Urlaub) beantragen und bewilligen; Soll gilt als erfüllt. | SOLL | «Folgt» | Im Test |
| TIM-F-12 | Buchungen korrigieren bzw. ergänzen per Antrag mit Begründung, Bestätigung durch vorgesetzte Person. | SOLL | «Folgt» | Im Test |
| TIM-F-13 | Monatsübersicht mit Zeitsaldo (Vortrag) und Ferienguthaben. | SOLL | «Folgt» | Im Test |
| TIM-F-14 | Monat einreichen, Visum der Schulleitung (optional mit EduKSX-Sign), Werte eingefroren. | SOLL | «Folgt» | Im Test |
| TIM-F-15 | Feiertage Kanton Zürich und Schulferien (aus `planner`) im Soll berücksichtigen, je Arbeitsmodell. | SOLL | – | Im Test |
| TIM-F-16 | Teamübersicht für Vorgesetzte: offene Anträge, Monate zum Visieren. | KANN | – | Im Test |
| TIM-F-17 | Lehrpersonen: Jahresarbeitszeit nach Berufsauftrag (Unterricht, Schule, Zusammenarbeit, Weiterbildung), Kürzung bei Absenzen über einem Monat, Übertrag des Saldos höchstens +300 h bzw. −50 h (ST-Z21; Werte ZU PRÜFEN). | SOLL (Schritt 4) | – (TI3) | Im Test |
| TIM-F-18 | Hinweis zu Beginn (einstellbar 11:45 bis 12:30) und Ende (nach 30 bis 60 Minuten) der Mittagspause, in der App, als Benachrichtigung und mit Ton. Bucht nie selbst. Auf Wunsch auch bei geschlossener App als Push mit neutralem Text über Apple, Google oder Mozilla; nur dann liegt die Einstellung auf dem Server. | SOLL (BESCHLOSSEN 2026-12-24, Auftrag im Chat und Kachel) | – | Im Test |
| TIM-F-19 | Arbeitsorte der Schule mit Umkreis, erfasst auf der Karte von swisstopo oder mit Koordinaten. Die Stempel-App erkennt Ankunft und Verlassen, solange sie offen ist, und erinnert oder startet die Zeit selbst, mit Versatz von 0 bis 30 Minuten. Freiwillig, von der Person eingeschaltet. | SOLL (BESCHLOSSEN 2026-12-24, Antwort im Chat) | – | Im Test |

### 5.2 Nicht fachlich

| ID | Anforderung | Priorität | Status |
| --- | --- | --- | --- |
| TIM-NF-01 | Buchungs-ID wird auf dem Gerät erzeugt; Übertragung idempotent (gleiche ID = gleiche Buchung). | MUSS | Im Test |
| TIM-NF-02 | Buchungen werden nie überschrieben (Storno/Korrektur mit Verweis) – vollständige Nachvollziehbarkeit. | MUSS | Im Test |
| TIM-NF-03 | Zeitprüfung: Gerätezeit gegen Serverzeit, Abweichung > 5 Min. wird markiert; keine Buchungen in der Zukunft. | MUSS | Im Test |
| TIM-NF-04 | Kein Standort auf dem Server; die Position wertet nur das Gerät aus und speichert keine Koordinaten (KONZEPT-PLATTFORM 4.2). Startet die App die Zeit selbst, entspricht die Buchung ungefähr der Ankunft; das steht vor dem Einschalten. Keine Gerätekennung ausser einer App-Installations-ID; keine Leistungsüberwachung. | MUSS | Im Test |
| TIM-NF-05 | Stempeln < 300 ms Antwort, App startet offline < 1 s. | SOLL | Im Test |
| TIM-NF-06 | Anmeldung nach KONZEPT-ANMELDUNG. Fürs Stempeln eine lange, je Gerät widerrufbare Sitzung mit kleinstem Recht (stempeln, heutiger Tag); Verlauf, Anträge und Verwaltung verlangen eine normale Anmeldung (TI4). | MUSS | Im Test |

## 6. Umsetzung

- **App:** PWA mit Service Worker; offene Buchungen liegen in einer Warteschlange auf dem Gerät (IndexedDB). Die Buchungs-ID
  entsteht auf dem Gerät, gleiche ID heisst gleiche Buchung.
- **Berechnung** von Ist, Pause und Saldo als reine Funktion auf dem Server. Referenz sind `assets/app.js` des Prototyps und die
  Ansicht `time.daily_totals`. Beispiel: 7:30–12:00 und 12:10–17:00 ergeben 560 Min. Anwesenheit, 10 Min. Pause, 20 Min.
  gesetzliche Pause und 540 Min. Ist.
- **Regeln mit Gültigkeit** (`valid_from`), damit eine Änderung vergangene Monate nicht verändert.
- **Tabellen** (Schema `time`): `working_time_rules`, `work_schedules`, `booking_types`, `bookings`; Ausbau `absence_types`,
  `absences`, `booking_corrections`, `vacation_entitlements`, `month_closings`.
- **API:** eigene Zeiten unter `/api/v1/me/…` (`/status`, `/bookings`, `/bookings/batch`, `…/cancellation`,
  `/bookings/clock-out-backdate`, `/days/{date}`, `/history`), Team und Verwaltung unter `/api/v1/org/…`. Ereignis
  `time.month_closing.changed`.

### Stand der Umsetzung (2026-12-24)

Der Auftrag von Markus Keller vom 24.12.2026 («arbeite alle Themen ab») gilt als Freigabe für alle vier Schritte. Wo das Konzept
offen war, ist die Umsetzung so gewählt, dass sie sich später ohne Verlust ändern lässt:

| Punkt | Umgesetzt | Bleibt offen | Verbindlichkeit | Status |
| --- | --- | --- | --- | --- |
| Pausenregel (TI2) | Stufen je Regel (`break_steps`), Vorgabe 5 h → 30 Min. | Abgleich mit dem Personalrecht (#17) | ZU PRÜFEN | Im Test |
| Anmeldung (TIM-NF-06, AN13) | Passkey mit PIN, Finger oder Gesicht (§3a), daneben E-Mail und Passwort mit zweitem Faktor (Passkey oder TOTP); 8 Wiederherstellungscodes; Vier-Augen-Sperre von 7 Tagen, Mail und zweite Person beim Zurücksetzen (ZF4 bis ZF7, PP6); Passkey-Pflicht mit Frist und Ausnahmen (PP1, PP7, PP10) (#15, #30) | OIDC der Schule | OFFEN | Im Test |
| Gerätesitzung (TI4) | 90 Tage ab letzter Benutzung, höchstens 12 Monate ab dem Verbinden (#32), höchstens 5 Geräte, widerrufbar, nur stempeln und heutiger Tag | Höchstdauer in AN19 nachführen ([EduKSX-Architektur#474](https://github.com/MarkusKeller8200/EduKSX-Architektur/issues/474)); Test #35 | BESCHLOSSEN | Im Test |
| Historie (TI6) | Saldovortrag und Ferienguthaben zum Stichtag, von Hand oder als CSV mit Vorschau (#16) | Abstimmung mit dem bisherigen System (TIM-P-09) | BESCHLOSSEN | Im Test |
| Vorgesetzte Person (TI7) | Zuordnung je Person mit Beginn und Ende, gepflegt von der Schulverwaltung | – | BESCHLOSSEN | Im Test |
| Korrektur (TIM-F-12) | Antrag für einen ganzen Tag mit allen Buchungen, Original bleibt als Storno | – | EMPFOHLEN | Im Test |
| Arbeitsmodell (TIM-F-10) | von der Schulverwaltung gepflegt | Übernahme aus `staffing` (#18) | OFFEN | In Arbeit |
| Feiertage (TIM-F-15) | Feiertage des Kantons Zürich berechnet; Schulferien von Hand im Kalender | Übernahme aus `planner` (#18) | OFFEN | In Arbeit |
| Visum mit `sign` (TIM-F-14) | Visum in der Anwendung, Werte eingefroren | Signatur über EduKSX-Sign (#19) | OFFEN | Offen |
| Zeiten aus einem externen System (Kapitel 1) | – | Schnittstelle beschreiben und bauen (#18) | OFFEN | Offen |
| NFC-Tag (TI5) | `/stempeln?aktion=tag`, dieselbe Adresse für alle Eingänge; Anleitung unter «Arbeitsorte» (#16) | Test mit echtem Tag und Handy | BESCHLOSSEN | Im Test |
| Datenbank | Tabellen im Schema `public`, SQLite oder PostgreSQL 18; Test mit zwei Schulen über alle Fachtabellen | Schema `time` und Row-Level-Security (G-06) erst bei gemeinsamer Datenbank und nach dem Entscheid DB-E5 in EduKSX-Architektur (#20) | ZU PRÜFEN | In Arbeit |
| Ereignis `time.month_closing.changed` | wird geschrieben (Outbox) | Zustellung an `flow` (#19) | OFFEN | In Arbeit |

### Abweichungen von KONZEPT-ANMELDUNG

Meldungen und zweite Person brauchen den Mailserver der Schule und eine Funktionsadresse (#30). Bis zur vollständigen Umsetzung gilt, nachzuführen über EduKSX-Architektur:

| Regel | Im Modul | Status |
| --- | --- | --- |
| PP2, PP10 Passkey-Pflicht | umgesetzt mit `eduksx/core` 0.19.0. Der tägliche Lauf schaltet sie ein, sobald Mailserver, Funktionsadresse, beide Notfallkonten und ein benutzter Passkey der Administration da sind; vorher gilt Passwort mit zweitem Faktor | Im Test |
| PP3 Wiederherstellungscode | führt unter der Pflicht nur zum Einrichten; ohne Pflicht meldet er zusammen mit dem Passwort an | Im Test |
| PP7 befristete Ausnahmen | 1 bis 90 Tage unter «Konten», nicht für erhöhte Rechte, ohne Grund | Im Test |
| PP11 neues Konto | strenger als das Konzept: Nach dem Passwort folgt ein zweiter Link an die eigene Adresse, weil die Administration den ersten kennt (Auflage 40) | Im Test |
| NK1 bis NK6 Notfallkonten | mit `eduksx:notfallkonto` aus `eduksx/core`, nur Betriebsstand (MX10); zweiter Faktor nur als TOTP, noch kein Sicherheitsschlüssel (NK3). Wer die Zugangsdaten versiegelt aufbewahrt (NK2), legt die Schule fest | Im Test |
| ZF4, ZF7 Meldungen beim Zurücksetzen | Mail an die Person und an die Funktionsadresse; dazu Meldungen bei neuem Faktor, geändertem Passwort, Passwort-Link und geänderter E-Mail. Ohne Mailserver nur Sicherheitsprotokoll und Hinweis unter «Konto» | Im Test |
| ZF5 Link an die bisherige Adresse | Link per Mail, 60 Minuten und einmal gültig. Statt des Passworts gilt immer ein persönlich übergebener Code. Ohne Mailserver übergibt die Administration den Link persönlich; er wirkt nur mit dem Passwort. Bis der neue Faktor steht, öffnet das Passwort allein nichts | Im Test |
| PP6 zweite Person bei privilegierten Konten | umgesetzt für Schulverwaltung und Vorgesetzte, auch 7 Tage nach dem Ende dieser Rechte; Administration nur auf dem Server (ZF10). Ohne Mailserver geht es für alle erhöhten Rechte nur auf dem Server | Im Test |
| KONZEPT-ROLLEN VM5, MX22 zweite Person beim Erteilen der Administration | umgesetzt innerhalb der Administration des Moduls; wer bestätigt, hat die Rolle seit mindestens 7 Tagen. Nicht umgesetzt: genehmigende Stelle nach E26, Karenz von 12 Monaten zwischen den zwei Personen, Referenz des Auftrags beim Befehl auf dem Server (P2) | Im Test |

### Rechte

| Recht (Scopes) | Mitarbeitende | Schulleitung (vorgesetzt) | Schulverwaltung |
|---|---|---|---|
| Stempeln – `time:bookings.read/.write`, `time:days.read` | eigene | eigene | eigene |
| Anträge – `time:{absences,booking-corrections,month-closings}.write` | eigene | eigene | eigene |
| Visum – `time:{absences,booking-corrections,month-closings}.admin` | – | eigenes Team | – |
| Verwaltung – `time:{working-time-rules,booking-types,work-schedules}.write` | – | – | ✓ |

### Schnittstellen

| Partner | Richtung | Inhalt |
| --- | --- | --- |
| `staffing` (Repo EduKSX-Staffing) | ← | Pensum und Arbeitsmodell aus dem Ereignis `staffing.release.employed` bzw. der freigegebenen Planung |
| `connect` | ← | Personen, Schuljahr |
| `planner` | ← | Ferien, Feiertage, unterrichtsfreie Tage |
| `sign` | ↔ | Monatsvisum als Signaturanfrage (freiwillig) |
| `flow` | → | Erinnerung «Monat einreichen», Ereignis `time.month_closing.changed` |
| Lohn- und Personalsysteme | → | Saldi und Abwesenheiten, nur über EduKSX-Connectors (ZU PRÜFEN) |

### Datenschutz

Abwesenheiten wegen Krankheit oder Unfall sind besonders schützenswert: nur Kategorie, nie eine Diagnose. Damit wird die
Folgenabschätzung bzw. Vorabkontrolle ein fester Schritt vor dem Echtbetrieb (DZ8). Zweck, Auswertungen und Fristen werden mit
den Mitarbeitenden besprochen.

## 7. Prüfpunkte vor dem Echtbetrieb

| Nr. | Prüfpunkt | Bereich | Status |
| --- | --- | --- | --- |
| TIM-P-01 | Pausenregel mit dem anwendbaren Personalrecht (kantonales/kommunales Personalrecht, ArG Art. 15) abgeglichen und als Regel hinterlegt. | Recht | Offen |
| TIM-P-02 | Sollzeit (42-h-Woche, 8:24), Arbeitstage, Feiertage und Behandlung der Schulferien je Personalkategorie geklärt. | Fachlich | Offen |
| TIM-P-03 | Zeiterfassung ist mit Personalvertretung/Mitarbeitenden besprochen; Zweck (keine Leistungs-/Verhaltensüberwachung) dokumentiert. | Datenschutz | Offen |
| TIM-P-04 | Aufbewahrungsfrist der Buchungen (ArGV 1 Art. 73: 5 Jahre, ZU PRÜFEN für öffentliches Personal) umgesetzt. | Datenschutz | Im Test |
| TIM-P-05 | Offline-Tests: Flugmodus, mehrere Tage offline, doppelte Übertragung, Uhrzeit des Geräts falsch, App neu installiert. | Tests | Im Test |
| TIM-P-06 | Berechnungstests: Tage über Mitternacht, Zeitumstellung März/Oktober, Pausen vor/nach 5 h, nachgetragenes Gehen, Storno. | Tests | Im Test |
| TIM-P-07 | PWA auf iOS und Android installiert und geprüft (Startbildschirm, Offline, Benachrichtigungen falls genutzt). | Tests | In Arbeit |
| TIM-P-08 | Gerät verloren: Gerätesitzung auf dem Server widerrufbar, sie erlaubt nur Stempeln und den heutigen Tag; lokale Daten verschlüsselt bzw. ohne Personendaten. | Sicherheit | Im Test |
| TIM-P-09 | Übernahme Saldovorträge/Ferien aus dem bisherigen System abgestimmt (Stichtag, Kontrolle durch Schulverwaltung). | Betrieb | Offen |
| TIM-P-10 | Pilot mit mind. 5 Personen über einen vollen Monat inkl. Monatsabschluss. | Abnahme | Offen |

Gemeinsame Prüfpunkte aller Module:

| Nr. | Prüfpunkt | Bereich | Status |
| --- | --- | --- | --- |
| G-01 | Datenschutz-Folgenabschätzung bzw. Vorabkontrolle nach IDG Kanton Zürich geprüft; Verzeichnis der Bearbeitungstätigkeiten nachgeführt. | Datenschutz | In Arbeit |
| G-02 | ISDS-Konzept (Schutzbedarf, Massnahmen) erstellt; Personendaten nur so viele wie nötig (Datenminimierung). | Datenschutz | Offen |
| G-03 | Datenhaltung und Sicherungen in der Schweiz; Auftragsbearbeitungsvertrag mit dem Betreiber. | Datenschutz | Offen |
| G-04 | Aufbewahrungs- und Löschfristen je Tabelle festgelegt (Archivgesetz, Personalrecht), Löschung bzw. Anonymisierung automatisiert. | Datenschutz | Im Test |
| G-05 | Anmeldung nach KONZEPT-ANMELDUNG umgesetzt: Passkey für Erwachsene (AN13), vor dem Echtbetrieb OIDC mit dem Mandanten der Schule (AN12), Ident als weiterer Anbieter; zwei Notfallkonten. | Sicherheit | In Arbeit |
| G-06 | Mandantentrennung technisch durchgesetzt (Row-Level-Security o. ä.) und mit Tests über zwei Mandanten belegt. | Sicherheit | In Arbeit |
| G-07 | Rechte-Matrix umgesetzt und je Rolle automatisiert getestet (positiv und negativ). | Sicherheit | Im Test |
| G-08 | Änderungsprotokoll (wer, wann, alt/neu) für alle fachlichen Tabellen; Protokolle manipulationssicher und mit Frist. | Sicherheit | In Arbeit |
| G-09 | Sicherheitsprüfung (OWASP ASVS Stufe 2, Penetrationstest) ohne offene hohe Befunde; CodeQL und Abhängigkeitsprüfung grün. | Sicherheit | Offen |
| G-10 | OpenAPI-Beschreibung vollständig, Konformitätstests gegen die laufende API grün (Fehlerformat, ETag/If-Match, Seiten). | Schnittstellen | Im Test |
| G-11 | Ereignisse an andere Module beschrieben, mit Wiederholung bei Ausfall und Idempotenz. | Schnittstellen | In Arbeit |
| G-12 | Barrierefreiheit WCAG 2.1 AA geprüft (Tastatur, Screenreader, Kontrast, Status nicht nur über Farbe). | Bedienung | Im Test |
| G-13 | Auftritt nach CI MarKusSXCH; keine Fremd-/Herstellernamen; Begriffe über EduKSX-Glossary. | Bedienung | In Arbeit |
| G-14 | Sicherung und Wiederherstellung getestet; RTO/RPO dokumentiert und eingehalten. | Betrieb | In Arbeit |
| G-15 | Überwachung (Verfügbarkeit, Fehler, Laufzeiten) ohne Personendaten in Protokollen; Betriebshandbuch vorhanden. | Betrieb | Offen |
| G-16 | Datenübernahme aus Prototyp bzw. Altsystem getestet; Testdaten des Prototyps nicht in der Produktion. | Betrieb | Offen |
| G-17 | Abnahme durch Projektverantwortliche:r mit Pilotschule; Schulung und Hilfetexte bereit. | Abnahme | Offen |

## 8. Offene Punkte

| Punkt | Verbindlichkeit | Status |
| --- | --- | --- |
| Pausenregel gegen das anwendbare Personalrecht prüfen. Zum Vergleich ArG Art. 15: mehr als 5,5 h 15 Min., mehr als 7 h 30 Min., mehr als 9 h 60 Min. | ZU PRÜFEN | Offen |
| Sollzeit (42-Stunden-Woche, 8:24 je Tag), Arbeitstage und Schulferien je Personalkategorie | ZU PRÜFEN | Offen |
| Aufbewahrung der Buchungen (ArGV 1 Art. 73: 5 Jahre; gilt das für öffentliches Personal?) | ZU PRÜFEN | Offen |
| Geänderte E-Mail: Links gehen an die bisherige, bis die neue bestätigt ist (Auflage 55); Präzisierung zu ZF5 und PP6, nachzuführen in EduKSX-Architektur | umgesetzt (#38) | Im Test |

## 9. Quellen

| Was | Wo |
| --- | --- |
| Klickbarer Prototyp | <https://markuskeller8200.github.io/EduKSX-Prototyp/zeiterfassung/> |
| Code und README des Prototyps | [`prototypen/zeiterfassung`](https://github.com/MarkusKeller8200/EduKSX-Prototyp/tree/68d93d22215ca56be4c53d2a5ce634650fb8dbab/prototypen/zeiterfassung) |
| Pflichtenheft (Ausgangslage dieses Konzepts) | [`docs/umsetzung/time/PFLICHTENHEFT.md`](https://github.com/MarkusKeller8200/EduKSX-Prototyp/blob/68d93d22215ca56be4c53d2a5ce634650fb8dbab/docs/umsetzung/time/PFLICHTENHEFT.md) |
| Datenbankstruktur (SQL) | [`docs/umsetzung/time/datenbank.sql`](https://github.com/MarkusKeller8200/EduKSX-Prototyp/blob/68d93d22215ca56be4c53d2a5ce634650fb8dbab/docs/umsetzung/time/datenbank.sql) |
| API-Beschreibung (OpenAPI) | [`docs/umsetzung/time/openapi.yaml`](https://github.com/MarkusKeller8200/EduKSX-Prototyp/blob/68d93d22215ca56be4c53d2a5ce634650fb8dbab/docs/umsetzung/time/openapi.yaml) |
| Konventionen Datenbank und API | [`docs/umsetzung/README.md`](https://github.com/MarkusKeller8200/EduKSX-Prototyp/blob/68d93d22215ca56be4c53d2a5ce634650fb8dbab/docs/umsetzung/README.md) |

Die Links zeigen auf den Stand 68d93d2 vom 17.12.2026. SQL und OpenAPI sind bewusst nur verlinkt, damit es keine zweite Fassung
gibt; sie kommen erst mit dem Grundgerüst als Migrationen und `openapi/time-v1.json` in dieses Repository. Dazu ausgewertet:
die Chats des Projekts «EduKSX-Prototyp» bis 15.12.2026.

## 10. Verlauf

- 2026-12-28: Gerätesitzung höchstens 12 Monate, `staffing` im Repo EduKSX-Staffing, Standort und Push nach KONZEPT-PLATTFORM 4.2 (#32).
- 2026-12-24: TIM-F-18 um Push ergänzt (#26), TIM-F-19 Arbeitsorte neu (#27), TIM-NF-04 nach dem Entscheid von Markus Keller
  angepasst: Standort nur auf dem Gerät. Eine native App mit Erkennung im Hintergrund folgt später (#29).
- 2026-12-24: TIM-F-18 Mittagshinweise ergänzt (#25).
- 2026-12-24: Schritte 1 bis 4 umgesetzt, Stand und Abweichungen in Kapitel 6; Status nachgeführt.
- 2026-12-24: Konzeptentwurf aus Prototyp 0.4.4, Pflichtenheft und Chats zusammengeführt; TI3 und TI4 per Kachel entschieden.
