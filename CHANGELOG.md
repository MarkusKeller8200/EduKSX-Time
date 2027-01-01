# Changelog – EduKSX-Time

Format angelehnt an [Keep a Changelog](https://keepachangelog.com/de/), Versionen nach
[Semantic Versioning](https://semver.org/lang/de/) (MAJOR.MINOR.PATCH). Neue Einträge kommen laufend unter
**Unveröffentlicht**; `python3 .github/blueprint/release.py set X.Y.Z --commit` macht daraus eine Version.

## [Unveröffentlicht]

### Neu

- Passkey-Pflicht für alle Konten: 30 Tage zum Einrichten, mit erhöhten Rechten 7. Danach öffnet das Passwort allein nichts mehr, und verbundene
  Geräte stempeln erst wieder mit Passkey. Die Administration erteilt unter «Konten» befristete Ausnahmen und schaltet die Pflicht unter «System»
  ein oder aus. Wer das Gerät verliert, richtet mit einem Wiederherstellungscode und einem Link per Mail einen neuen Passkey ein (#30).
  **Übernahme nötig:** Sind Mailserver, `EDUKSX_ACCOUNT_CONTACT`, beide Notfallkonten und ein benutzter Passkey der Administration da, schaltet
  der tägliche Lauf die Pflicht von selbst ein. Wer das nicht will, setzt vorher `EDUKSX_PASSKEY_REQUIRED=false`. Siehe [DEPLOY.md](docs/DEPLOY.md).
- Zwei Notfallkonten für den Ausfall der Anmeldung, angelegt und geändert nur auf dem Server mit `eduksx:notfallkonto`. Sie sehen nur den
  Betriebsstand. Jede Änderung, jede Anmeldung und ein falscher zweiter Faktor gehen an zwei Funktionsadressen; «System» zeigt den Stand (#30).
  Einrichten nach [DEPLOY.md](docs/DEPLOY.md): `EDUKSX_EMERGENCY_CONTACTS` und Mailserver (`MAIL_MAILER=smtp`).
- Zweiten Faktor zurücksetzen mit Mail: Die Person erhält einen Link, die Administration übergibt einen Code persönlich. Bei erhöhten Rechten
  bestätigt eine zweite Person der Administration unter «Konten». Jedes Zurücksetzen geht auch an eine Funktionsadresse (#30).
  Einrichten nach [DEPLOY.md](docs/DEPLOY.md): `EDUKSX_ACCOUNT_CONTACT` und Mailserver.
- Die Rolle «Administration» beantragt eine Person, eine zweite bestätigt sie unter «Konten». Bis dahin bleibt die bisherige Rolle, ein neues
  Konto beginnt als Mitarbeitende. Ohne zweite Person erteilt `time:admin-anlegen` die Rolle auf dem Server (#30).
- Ändert die Administration die E-Mail eines schon benutzten Kontos, gehen Links und Meldungen weiter an die bisherige, bis die neue bestätigt
  ist. Das tut die Person unter «Konto» mit ihrem zweiten Faktor oder eine andere Person der Administration unter «Konten», sonst
  `time:email-bestaetigen` auf dem Server. Bis dahin gelten beide E-Mails für die Anmeldung (#38).
- Mit Mailserver erhält die Person eine Meldung bei neuem zweitem Faktor, geändertem Passwort, neuem Passwort-Link und geänderter E-Mail (#30).

### Geändert

- Ein Konto der Administration ohne zweiten Faktor erhält Links und eine neue E-Mail nur noch über den Server (#30).
- Zweiten Faktor zurücksetzen: Mit Mailserver gibt die Administration an, wie sie die Anfrage geprüft hat, persönlich vor Ort oder mit einem
  Rückruf auf eine bekannte Nummer. Bei erhöhten Rechten ist die Angabe Pflicht und steht im Sicherheitsprotokoll (KONZEPT-ANMELDUNG ZF11, #46).
- `eduksx/core` auf 0.19.0 (bisher 0.13.0), mit drei neuen, leeren Tabellen. **Übernahme nötig:** `eduksx:zweiter-faktor` und
  `eduksx:notfallkonto` brauchen neu `--kuerzel`; Zurücksetzen und Anlegen bestätigt eine zweite Person mit `--bestaetigen`. Siehe
  [DEPLOY.md](docs/DEPLOY.md) (#46).
- Bei Konten mit erhöhten Rechten gibt die Administration auch vor einem Passwort-Link, einem 2FA-Link, einer neuen E-Mail und dem Entsperren
  an, wie sie die Anfrage geprüft hat (#46).
- Dialoge aus Tabellen stehen linksbündig statt rechtsbündig (#46).
- Ist ein Konto nach 10 falschen Passwörtern gesperrt, nennt die Anmeldung die Wartezeit in Minuten und weist auf den Passkey hin (#46).
- Ohne Mailserver oder Funktionsadresse setzen Konten mit erhöhten Rechten ihren zweiten Faktor nur noch über den Server zurück (#30).
- Nach dem Zurücksetzen öffnet das Passwort allein nichts mehr, bis der neue Faktor eingerichtet ist. Offene Links der Administration
  gelten nach der Aktualisierung nicht mehr; bitte bei Bedarf neu erstellen (#30).
- `eduksx/core` auf 0.13.0 (bisher 0.12.0-beta.12), dazu die leeren Tabellen für die spätere Anmeldung über einen Anbieter. Der Planer
  arbeitet die Warteschlange jede Minute ab (#30).
- Ein verbundenes Gerät meldet sich spätestens nach 12 Monaten neu an, auch bei täglicher Benutzung (#32).
- Der tägliche Löschlauf entfernt die Push-Adresse, sobald die Verbindung des Geräts abgelaufen ist (#32).
- Mittagshinweise bei geschlossener App sind in Produktion ausgeschaltet, bis die Schule sie freigibt (`TIME_PUSH=true`). **Übernahme
  nötig** auf einem Testserver mit `APP_ENV=production`: `TIME_PUSH=true` setzen (#32).
- Die Einstellungen der Stempel-App sagen vor dem Einschalten, dass eine automatisch gestartete Zeit ungefähr der Ankunft entspricht
  und was der Push-Dienst erfährt (#32).
- KONZEPT-TIME nennt EduKSX-Staffing als Ort des Moduls `staffing` und folgt KONZEPT-PLATTFORM 4.2 (#32).

### Behoben

- `egulias/email-validator` auf 4.0.7: schliesst zwei gemeldete Sicherheitslücken der Stufe «hoch» in der Prüfung von E-Mail-Adressen (#30).
- Bauwerkzeug `vite-plus` auf 1.12.0: schliesst gemeldete Sicherheitslücken der Stufe «hoch», die nur beim Entwickeln und Bauen bestehen (#30).
- Eine einzelne Person der Administration konnte ein Konto ohne zweiten Faktor mit Passwort-Link und kurzem Wechsel der Rolle samt
  Passkey übernehmen. Nach einem solchen Eingriff lässt sich 7 Tage kein zweiter Faktor allein mit dem Passwort einrichten, und dieselbe
  Person setzt 7 Tage statt 24 Stunden nicht beides zurück (KONZEPT-ANMELDUNG PP6, ZF10) (#35).
- Ein offener Link der Administration gilt nach dem Sperren und Entsperren des Kontos nicht wieder (#35).

### Sicherheit

- `vite-plus` 1.12.0 samt Vite-Alias behebt Sicherheitsmeldungen im Werkzeug für das Bauen der Oberfläche.
- `egulias/email-validator` 4.0.7 behebt zwei Sicherheitsmeldungen: eingeschleuste SMTP-Befehle und hohe Rechenlast durch präparierte Adressen.

## [0.1.0] – 2026-12-28

### Neu

- Stempel-App: kommen, Pause, gehen mit Buchungsart, laufender Zeit, Tagesachse mit Soll-Marke, Zurücknehmen in den ersten zwei
  Minuten und Nachtragen eines vergessenen Gehens. Installierbar, hell und dunkel, auch ohne Netz.
- Hinweise zu Beginn und Ende der Mittagspause mit Benachrichtigung und Ton, einstellbar unter «Mehr» (#25),
  auf Wunsch auch bei geschlossener App als Push ohne Namen und Zeiten (#26).
- Arbeitsorte mit Karte von swisstopo. Die offene Stempel-App erkennt Ankunft und Verlassen und erinnert ans Stempeln oder startet
  die Zeit selbst, auf Wunsch einige Minuten nach der Ankunft (#27).
- Verbundenes Gerät: lange, widerrufbare Sitzung, die nur stempeln und den heutigen Tag zeigen darf.
- Verlauf, Monat mit Saldovortrag und Ferien, Monatsabschluss mit Visum und eingefrorenen Werten.
- Abwesenheiten und Korrekturen als Antrag mit Entscheid der vorgesetzten Person.
- Team: offene Anträge und Monate zum Visieren, Einsicht wird protokolliert.
- Jahresarbeitszeit der Lehrpersonen nach Berufsauftrag mit Kürzung und begrenztem Übertrag.
- Verwaltung: Regeln mit Gültigkeit, Arbeitsmodelle, Ferienguthaben, Saldovorträge, Kalender mit den Feiertagen des Kantons
  Zürich, Konten, Impressum, Betriebsstand, CSV-Export der Monatssummen.
- Schnittstelle `/api/v1` mit OpenAPI 3.1, Darstellung unter `/api/docs` und Postman-Sammlung.
- Hilfe mit Bildern, Datenschutz, Einsatz von KI, Impressum, Versionen und Sitemap.
- Docker-Image und `scripts/deploy-lokal.sh` bzw. `.cmd`: Stand holen, zusammenführen, bauen und lokal als `eduksx-time` starten.
- `docker/compose.yaml` für einen Server mit PostgreSQL 18.
- `scripts/deploy-lokal.sh` läuft auch, wenn die Git-Konfiguration GitHub-Adressen auf SSH umschreibt.
- Rückgängig-Taste ragt auf schmalen Handys nicht mehr über den Rand.
- Hell, Dunkel oder «Wie System» wählbar in der Stempel-App und bei der Anmeldung, wie schon auf den übrigen Seiten. Die
  API-Beschreibung folgt der Wahl (#23).
- Einmalpasswort für die Demo: `scripts/einmalpasswort-demo.html` zeigt den Code für Leitung und Administration.
- Passkeys: anmelden mit PIN, Finger oder Gesicht statt Passwort, als zweiter Faktor und vor heiklen Schritten; verwalten unter
  «Konto» (#15).
- NFC-Tag am Eingang: öffnet die Stempel-App mit «Kommen» oder «Gehen» zum Bestätigen (#16).
- Saldo und Ferien aus der bisherigen Zeiterfassung als CSV für alle Personen übernehmen, mit Vorschau (#16).
- Folgenabschätzung, Verzeichnis und Nachweis ISMS als Entwurf (#21).

### Geändert

- Oberfläche auf EduKSX-UI 0.18.0 (bisher 0.13.0): Die eingeklappte Seitenleiste zeigt je Hauptmenü ein Symbol mit Kurzwort. Der Stil
  bleibt Klassisch (#33).
- GitHub-Blueprint 0.17.0: Veröffentlichen der Projektseite in zwei Schritten, Prüfungen und Ablauf-Doku nachgeführt (#33).

### Sicherheit

- Ein zweiter Faktor für Vorgesetzte, Schulverwaltung und Administration wird nur noch mit einem Link der Administration und dem
  eigenen Passwort eingerichtet. Wer den Faktor zurücksetzt, kann 24 Stunden lang nicht auch das Passwort zurücksetzen.
- Der Schlüssel der Authenticator-App liegt bis zur Bestätigung nur in der Sitzung.

### Datenschutz

- Die Schulverwaltung erhält Arbeit und Abwesenheit auch über die Schnittstelle nur zusammengezählt.
- Der Standort bleibt auf dem Gerät, freiwillig und ohne gespeicherte Koordinaten. Die Seite «Datenschutz» nennt Push-Dienste und
  swisstopo.
- Täglicher Löschlauf nach Frist, Export der eigenen Daten, keine Diagnose bei Krankheit und Unfall. Die Befunde der Prüfung vom
  24.12.2026 stehen im [Register der Auflagen](docs/DATENSCHUTZ-AUFLAGEN.md).

### Bekannte Einschränkungen

- Noch nicht für den Echtbetrieb: Der Test auf echten Handys und die letzte Nachprüfung zum Datenschutz (Auflagen 20 und 31 bis
  35) stehen aus (#35), ebenso die Vorabkontrolle (#3) und der Abgleich mit dem Personalrecht (#17).
