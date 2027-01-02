# Register der Datenschutz-Auflagen – EduKSX-Time

Hier stehen die Auflagen aus den Datenschutzprüfungen (anwendbares Recht: IDG (Kanton Zürich)). Das Register gilt ab
Personendaten. Berührt eine Arbeit Personendaten, Anmeldung, Rechte, Protokolle, Exporte, Schnittstellen oder externe Dienste, prüft sie der
Subagent `privacy-reviewer`: zuerst den Plan, dann die Umsetzung. Eine solche Arbeit gilt erst als fertig, wenn ihre
Auflagen hier erfüllt sind. Das Register ist keine Rechtsauskunft und keine Aussage, dass das Projekt
datenschutzkonform ist. Es enthält keine Personendaten.

**Status je Auflage:** Offen, In Arbeit, Im Test, 🟢 Erledigt. Eine Auflage setzt erst die Nachprüfung bzw.
Projektverantwortliche:r auf «Erledigt». Offene Auflagen werden nachgeführt, nie stillschweigend gestrichen.

**Beta-Regel (ab «besonders schützenswert»):** Ein Pull Request darf als Beta gemergt werden, wenn nur Auflagen der Schwere «vor dem Echtbetrieb» offen sind; blockierende Auflagen sind vorher erfüllt. Vor dem Echtbetrieb werden alle Einwände, besonders die des Datenschutzes, in einer abschliessenden Prüfung erneut aufgenommen.

## Prüfungen

Geprüft hat jeweils der `privacy-reviewer` in eigenem Kontext, nicht die Stelle, die geplant oder umgesetzt hat.

| Prüfung | Datum | Gegenstand (Plan, Issue, PR) | Urteil | Auflagen |
| ------- | ----- | ---------------------------- | ------ | -------- |
| P1 | 2026-12-24 | Umsetzung der Schritte 1 bis 4 (vor dem ersten Pull Request) | unbedenklich mit Auflagen, nichts Blockierendes | 1–11 |
| P2 | 2026-12-24 | Umsetzung Push, Arbeitsorte und Standort auf dem Gerät (#25, #26, #27; Pull Request #28) | unbedenklich mit Auflagen, nichts Blockierendes | 12–17 |
| P3 | 2026-12-24 | Plan Passkeys (#15) | unbedenklich mit Auflagen, eine blockierend | 18–25 |
| P4 | 2026-12-24 | Umsetzung Passkeys (#15), Saldo und Ferien per CSV, NFC-Tag (#16); Nachprüfung 1–22, 24 und 25 | unbedenklich mit Auflagen, nichts Blockierendes | 26–30 |
| P5 | 2026-12-24 | Nachprüfung 6, 7, 13 und 18 bis 30 | nicht freigegeben, eine blockierend; danach behoben | 31–35 |
| P6 | 2026-12-28 | Nachprüfung 20 und 31 bis 35; Umsetzung Höchstdauer der Gerätesitzung (#32) | #32 unbedenklich; 20 und 33 nicht erledigt, danach behoben | 36–38 |
| P7 | 2026-12-28 | Nachprüfung 36 bis 38 | 37 und 38 erledigt; 36 nach 25 bis 73 Stunden umgehbar, danach Frist auf 7 Tage verlängert | – |
| P8 | 2026-12-28 | Nachprüfung 36 nach der Verlängerung | teilweise erfüllt, nichts Blockierendes | 39–41 |
| P9 | 2026-12-28 | Umsetzung Notfallkonten mit `eduksx/core` 0.13.0 (#30) | eine blockierend, danach behoben | 42–44 |
| P10 | 2026-12-28 | Plan zum Zurücksetzen mit Mail und zweiter Person (#30) | eine blockierend, vor der Umsetzung eingearbeitet | – |
| P11 | 2026-12-28 | Umsetzung dazu | nicht freigegeben, eine blockierend; danach alle behoben | 45–48 |
| P12 | 2026-12-31 | Plan zur zweiten Person beim Erteilen der Administration (#30) | unbedenklich mit Auflagen, eingearbeitet | – |
| P13 | 2026-12-31 | Umsetzung dazu; Nachprüfung 41 und 45 bis 48 | 41 und 45 bis 48 bestätigt; unbedenklich mit Auflagen, danach behoben | 49–51 |
| P14 | 2026-12-31 | Plan zur Passkey-Pflicht (#30) | nicht freigegeben, vier blockierend; vor der Umsetzung eingearbeitet | – |
| P15 | 2026-12-31 | Umsetzung dazu | nicht freigegeben, eine blockierend; danach behoben, ausser 55 | 52–60 |
| P16 | 2027-01-01 | Nachprüfung zur Passkey-Pflicht (PR #53) | nichts blockierend; Hilfe, Frist, Auskunft und R3 danach behoben | – |
| P17 | 2027-01-01 | Plan zur geänderten E-Mail und zum Prüfweg (#38, #46) | nicht freigegeben, drei blockierend; eingearbeitet, der Passwort-Link ohne Pflicht bleibt als R3 | – |
| P18 | 2027-01-01 | Umsetzung dazu | unbedenklich mit Auflagen; 62 und 63 danach behoben | 61–63 |
| P19 | 2027-01-02 | Nachprüfung der Behebungen zu P18 (PR #54) | nichts blockierend; Meldung beim Zurücknehmen, Adressen der Notfallkonten, Texte und fehlende Tests danach behoben | – |

Urteile: «unbedenklich», «unbedenklich mit Auflagen» oder «nicht freigeben». Ein Urteil über einen Plan gilt nicht für
die Umsetzung.

**Nachprüfungen P4 bis P6:** 1 bis 19, 21, 22 und 24 bis 30 sind am Code als behoben bestätigt; 27 galt nur für SQLite, siehe 31.
20 hatte Restlücken, daraus sind 32 bis 34 entstanden. P6 bestätigt 31, 32, 34 und 35 am Code;
20 und 33 liessen sich über einen Rollenwechsel umgehen, siehe 36.

**Nicht geprüft:** Hosting und Verträge, Rechtsgrundlage und Fristen im Personalrecht, Vorabkontrolle (Issue #3), Bekanntgabe ins
Ausland durch die Push-Dienste, Verhalten auf echten Handys.

## Auflagen

| Nr. | Prüfung | Schwere | Kurztext | Fundstelle bzw. Umsetzung | Status |
| --- | ------- | ------- | -------- | ------------------------- | ------ |
| 1 | P1 | vor dem Echtbetrieb | Gerätesitzung und gespeicherter Stand verraten den Grund einer Abwesenheit; nach der Abmeldung blieb der Tag auf dem Gerät | Antwort aus `app/Http/Present.php` ohne Abwesenheiten, `resources/js/stamping/store.ts` löscht bei 401 | 🟢 Erledigt |
| 2 | P1 | vor dem Echtbetrieb | `docker/.env` und `docker/secrets/` könnten ins Image gelangen | `.dockerignore` | 🟢 Erledigt |
| 3 | P1 | vor dem Echtbetrieb | Vorgesetzte sehen Monate vor ihrer Zuordnung | `app/Time/Team.php`, Test in `MonthClosingTest` | 🟢 Erledigt |
| 4 | P1 | vor dem Echtbetrieb | Alte Zeiten liessen sich als frische Buchung senden, ohne Kennzeichen | `sent_at` ist Pflicht, Kennzeichen «später übertragen», Test in `StampingTest` | 🟢 Erledigt |
| 5 | P1 | vor dem Echtbetrieb | Löschlauf erfasst Konten Ausgetretener, alte Zuordnungen und Sicherungen nicht | `time:loeschfristen`, Test in `AdministrationTest` | 🟢 Erledigt |
| 6 | P1 | vor dem Echtbetrieb | Ausfall des Löschlaufs fällt nicht auf | Neustart in `docker/entrypoint.sh`, Warnung unter «System» | 🟢 Erledigt |
| 7 | P1 | vor dem Echtbetrieb | Schulverwaltung erhält mehr als die Monatssummen (Begründungen, Krankheit im Export) | Antwort nur mit Summen, CSV fasst Ist und Abwesenheit zusammen, Test in `AdministrationTest` | 🟢 Erledigt |
| 8 | P1 | Hinweis | Gerätesitzung konnte frühere Tage lesen | `StampingController::day` nur heute bzw. Tag der offenen Buchung | 🟢 Erledigt |
| 9 | P1 | Hinweis | Vorgesetzte zuordnen ohne erneute Bestätigung | `eduksx.step-up` auf der Zuordnung | 🟢 Erledigt |
| 10 | P1 | Hinweis | Zweiter Faktor in offener Sitzung ohne Passwort einrichtbar | aktuelles Passwort verlangt | 🟢 Erledigt |
| 11 | P1 | Hinweis | Export der eigenen Daten unvollständig | Kennzeichen und Storno im Export ergänzt | 🟢 Erledigt |
| 12 | P2 | vor dem Echtbetrieb | Auf einem geteilten Gerät erreichen Mittagshinweise der Person davor die nächste | `app/Auth/DeviceSessions.php` beendet Sitzungen derselben Installation, `endpoint_hash` ist eindeutig, Test in `LunchPushTest` | 🟢 Erledigt |
| 13 | P2 | vor dem Echtbetrieb | Spuren der Hinweise blieben nach dem Abmelden im Browser | `TRACES` in `resources/js/stamping/notify.ts`, gelöscht bei 401 und bei Kontowechsel | 🟢 Erledigt |
| 14 | P2 | vor dem Echtbetrieb | Eintreffen des Push lässt auf Arbeit schliessen, Texte sagten es nicht | Seite «Datenschutz», Einstellung, `docs/DATENSCHUTZ.md` | 🟢 Erledigt |
| 15 | P2 | Hinweis | Verwaltung kann den eigenen Standort als Arbeitsort speichern | Hinweis im Formular und auf der Seite «Datenschutz» | 🟢 Erledigt |
| 16 | P2 | Hinweis | Benachrichtigungen nannten Zeiten und Arbeitsort auf dem Sperrbildschirm | neutrale Texte in `reminders.ts`, `places.ts`, `use-places.ts` | 🟢 Erledigt |
| 17 | P2 | Hinweis | Push-Schlüssel könnte ins Image gelangen | `.dockerignore` | 🟢 Erledigt |
| 18 | P3 | blockierend | Zweiter Faktor mit leerem oder unbestätigtem Schlüssel umgehbar | `SecondFactor::check` verlangt `User::hasTotp`, Test in `PasskeyTest` | 🟢 Erledigt |
| 19 | P3 | vor dem Echtbetrieb | Ersteinrichtung bei Pflicht allein mit dem Passwort | nur mit Link der Administration und Passwort, `SetupLink`, Test in `LoginTest` | 🟢 Erledigt |
| 20 | P3 | vor dem Echtbetrieb | Eine einzelne Person der Administration kann ein Konto übernehmen | `app/Auth/Recovery.php`, Sperre von 7 Tagen (P7), Test in `PasskeyTest` | Im Test |
| 21 | P3 | vor dem Echtbetrieb | Fremder Passkey überlebt den Passwortwechsel | Hinweis zur Prüfung unter «Konto» nach Passwortwechsel und neuem Passkey | 🟢 Erledigt |
| 22 | P3 | vor dem Echtbetrieb | Zurücksetzen lässt Gerätesitzungen offen | `Sessions::endEverywhere` in derselben Transaktion | 🟢 Erledigt |
| 23 | P3 | vor dem Echtbetrieb | Abweichungen vom Konzept benennen und über EduKSX-Architektur führen | KONZEPT-TIME Kapitel 6 «Abweichungen»; Meldung an EduKSX-Architektur offen | In Arbeit |
| 24 | P3 | Hinweis | Reste nach dem letzten Faktor | Codes werden gelöscht, 15 Zeichen ohne Pflicht zum Faktor | 🟢 Erledigt |
| 25 | P3 | Hinweis | E-Mail liegt beim Anbieter synchronisierter Passkeys | Seite «Datenschutz», Formular, `docs/DATENSCHUTZ.md` Kapitel 4 | 🟢 Erledigt |
| 26 | P4 | vor dem Echtbetrieb | Vorbereiteter Schlüssel der Authenticator-App bleibt liegen | Schlüssel nur in der Sitzung und erst nach dem Passwort, Test in `PasskeyTest` | 🟢 Erledigt |
| 27 | P4 | vor dem Echtbetrieb | Alter Link umgeht die Sperre | Jeder Eingriff macht ältere Links ungültig, Test in `PasskeyTest` | 🟢 Erledigt |
| 28 | P4 | vor dem Echtbetrieb | Sperre merkt sich nur den letzten Eingriff | Tabelle `account_recoveries` mit allen Eingriffen, auch E-Mail, Test in `PasskeyTest` | 🟢 Erledigt |
| 29 | P4 | vor dem Echtbetrieb | Administration herabstufen und dann zurücksetzen | Entzug sperrt beides 7 Tage, Test in `PasskeyTest` | 🟢 Erledigt |
| 30 | P4 | Hinweis | Angaben zum Zurücksetzen ohne Frist | `time:loeschfristen` löscht sie nach Ablauf der Links | 🟢 Erledigt |
| 31 | P5 | blockierend | Links scheitern auf PostgreSQL (`max` auf UUID) | sortierte Abfrage, Tests auf PostgreSQL 18 | 🟢 Erledigt |
| 32 | P5 | vor dem Echtbetrieb | Selbst angelegtes Zweitkonto der Administration umgeht die Sperre | Bestätigung durch eine zweite Person (`AdminRequests`), Test in `AdminRequestTest`; dazu 24 Stunden Wartefrist nach Erteilen der Rolle | 🟢 Erledigt |
| 33 | P5 | vor dem Echtbetrieb | Passwort-Link reicht für den Passkey eines bestehenden Kontos ohne Faktor | nur vor der ersten Anmeldung, Test in `PasskeyTest`; Restrisiko in der Folgenabschätzung R3 | Im Test |
| 34 | P5 | vor dem Echtbetrieb | Gleichzeitige Eingriffe umgehen die Sperre | Transaktion mit Zeilensperre in `UserController` | 🟢 Erledigt |
| 35 | P5 | Hinweis | Eingriffe bleiben in der Historie, Server-Befehle ohne Sperre und Protokoll | keine Historie für `account_recoveries`; Eingriffe auf dem Server sperren für alle und werden protokolliert | 🟢 Erledigt |
| 36 | P6 | vor dem Echtbetrieb | Passwort-Link und kurzer Rollenwechsel reichen für einen Passkey (Lücke in 20 und 33) | `Recovery::mayEnrollWithPassword` und Sperre, je 7 Tage ab dem gesetzten Passwort (P7), Test in `PasskeyTest` | Im Test |
| 37 | P6 | vor dem Echtbetrieb | Push in Produktion nicht gesperrt, obwohl Ausland und Freiwilligkeit ungeklärt sind | `TIME_PUSH`, in Produktion aus, Test in `LunchPushTest` | 🟢 Erledigt |
| 38 | P6 | Hinweis | Alter Link gilt nach Sperren und Entsperren wieder | `Recovery::version`, Test in `PasskeyTest` | 🟢 Erledigt |
| 39 | P8 | vor dem Echtbetrieb | Nach dem Zurücksetzen des zweiten Faktors genügt bei Konten ohne erhöhte Rechte das Passwort für einen Passkey (ZF5) | `users.factor_link_required_at`, Test in `FactorResetTest`; P11 bestätigt | 🟢 Erledigt |
| 40 | P8 | vor dem Echtbetrieb | Nie benutzte Konten und freiwillig eingerichtete Passkeys: ein Merkmal allein genügt | Meldung per Mail mildert es; unter der Passkey-Pflicht braucht der erste Passkey zusätzlich den Link an die eigene Adresse (PP10), Test in `PasskeyDutyTest`; ohne Pflicht und während einer Ausnahme bleibt es bei R3 | Im Test |
| 41 | P8 | Hinweis | Sperren beendet begonnene Anmeldungen und geöffnete Einrichtungen nicht in jedem Fall; Passwort-Link ohne Zeilensperre | `Recovery::version`, Zeilensperren beim Passwort und beim Einrichten, Test in `FactorResetTest` | 🟢 Erledigt |
| 42 | P9 | blockierend | Gestörtes Protokoll verhindert die Meldung zur Anmeldung eines Notfallkontos (NK4) | Meldung zuerst, Test in `EmergencyAccountTest` | Im Test |
| 43 | P9 | vor dem Echtbetrieb | Nicht versandte Meldungen bleiben unbemerkt, wenn der Planer steht | Warnung unter «System», Test in `EmergencyAccountTest` | Im Test |
| 44 | P9 | Hinweis | Notfallkonto erreicht `me/step-up` | Route nur für Konten von Personen, Test in `EmergencyAccountTest` | Im Test |
| 45 | P11 | blockierend | Link per Mail übernimmt den Host der Anfrage und lässt sich fälschen | `SetupLink` nimmt `APP_URL`, Test in `FactorResetTest` | 🟢 Erledigt |
| 46 | P11 | vor dem Echtbetrieb | Geheimnis des Links im Zugriffsprotokoll des Webservers | `docker/apache.conf`, mit Apache nachgeprüft | 🟢 Erledigt |
| 47 | P11 | vor dem Echtbetrieb | Befehl des Moduls läuft neben einem offenen Vorgang des Core, ohne Meldungen | mit Mailserver nur `eduksx:zweiter-faktor`; sonst verfallen offene Vorgänge, Meldung an die Person, Test in `FactorResetTest` | 🟢 Erledigt |
| 48 | P11 | vor dem Echtbetrieb | Eine am selben Tag beendete Zuteilung als vorgesetzte Person hinterlässt keine Spur, danach genügt eine Person | `PeopleController::endSupervisor`, Test in `FactorResetTest` | 🟢 Erledigt |
| 49 | P13 | vor dem Echtbetrieb | Wer bestätigt, konnte den Zugang vorher selbst übernommen haben | `AdminRequests::confirm`, Test in `AdminRequestTest` | Im Test |
| 50 | P13 | vor dem Echtbetrieb | Auf dem Server angelegte Administration vor der ersten Anmeldung übernehmbar | Passwort-Link und E-Mail ohne zweiten Faktor nur auf dem Server, Test in `AdminRequestTest` | Im Test |
| 51 | P13 | Hinweis | Gleichzeitiges Bestätigen und Ändern konnten einander sperren | gleiche Reihenfolge der Sperren in `AdminRequests` | Im Test |
| 52 | P15 | blockierend | Datenauskunft der Person brach ab | `PersonalExport`, Test in `PasskeyDutyTest` | Im Test |
| 53 | P15 | vor dem Echtbetrieb | Hilfe und Seite «Datenschutz» nannten Pflicht, Frist, Ausnahme und verlorenes Gerät nicht oder falsch (PP12) | Seiten «Hilfe» und «Datenschutz» | Im Test |
| 54 | P15 | vor dem Echtbetrieb | Anleitung für Befehle zu zweit und für das Ausschalten auf dem Server fehlte | `docs/DEPLOY.md` | Im Test |
| 55 | P15 | vor dem Echtbetrieb | Eine Person der Administration ändert Adresse und Passwort eines Kontos, wartet 7 Tage und richtet den Passkey selbst ein; besteht schon einer, setzt sie ihn vorher zurück (gewöhnliche Konten ohne zweite Person) | `AddressChange`: Links gehen an die bisherige E-Mail, bis die Person oder eine andere Person der Administration die neue bestätigt; Test in `AddressChangeTest`. Gilt mit Mailserver und Funktionsadresse, sonst siehe 61 | Im Test |
| 56 | P15 | Hinweis | Unbenutzter, verlorener Passkey von vor der Pflicht führte zu keinem Weg weiter | `PasskeyDuty::lacksPasskey`, Test in `PasskeyDutyTest` | Im Test |
| 57 | P15 | Hinweis | Korrigierte Adresse eines nie benutzten Kontos verlangt immer das Zurücksetzen | gewollt; steht in der Hilfe und in `docs/DEPLOY.md` | Im Test |
| 58 | P15 | Hinweis | Sperre ohne Passkey blieb nach ausgeschalteter Pflicht bestehen | `PasskeyDuty::restored`, Test in `PasskeyDutyTest` | Im Test |
| 59 | P15 | Hinweis | Begrenzung je Adresse bremst viele gleichzeitige Einrichtungen | eigene Begrenzung `passkey-setup`; geprüft werden Geheimnisse weiter mit `login` | Im Test |
| 60 | P15 | Hinweis | Referrer der Seiten hinter Links vom Webserver überschrieben; Reverse Proxy protokolliert den Pfad | `docker/apache.conf`, Hinweis in `docs/DEPLOY.md` | Im Test |
| 61 | P18 | vor dem Echtbetrieb | Ohne Mailserver oder Funktionsadresse und ohne Passkey-Pflicht erhält dieselbe Person der Administration Passwort-Link und nach 7 Tagen den 2FA-Link eines gewöhnlichen Kontos | Mailserver und `EDUKSX_ACCOUNT_CONTACT` vor dem Echtbetrieb einrichten; Ausnahme nach KONZEPT-ANMELDUNG ZF5 | Offen |
| 62 | P18 | vor dem Echtbetrieb | Die Person bestätigt ungesehen eine nochmals geänderte E-Mail | Bestätigt wird nur die angezeigte E-Mail, Test in `AddressChangeTest` | Im Test |
| 63 | P18 | Hinweis | Mit zwei gültigen E-Mails doppelt so viele Versuche für das Passwort | Die Versuche zählen für das Konto | Im Test |

Schwere: blockierend (vor dem Merge), vor dem Echtbetrieb, Hinweis. Nummern werden nicht neu vergeben.
