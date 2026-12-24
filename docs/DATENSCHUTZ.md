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
| Gerät | heutiger Tag, noch nicht übertragene Buchungen, ohne Namen | Speicher des Browsers | – | Im Test |

Offen: Hosting (Ort, Anbieter), Verzeichnis der Bearbeitungstätigkeiten.

## 2. Aufbewahrung und Löschung

**Status: OFFEN**

`time:loeschfristen` läuft täglich, der letzte Lauf steht unter «System». Die Fristen sind Vorgaben und **ZU PRÜFEN**.

| Datenart | Frist | Status |
| --- | --- | --- |
| Buchungen, Abwesenheiten, Korrekturen, Monate | 60 Monate (`TIME_RETENTION_MONTHS`), danach bleibt nur der Saldo | Im Test |
| Konten Ausgetretener, beendete Arbeitsmodelle und Zuordnungen | sobald keine Zeiten mehr aufbewahrt werden | Im Test |
| Gerätesitzungen | enden nach 90 Tagen ohne Benutzung, 30 Tage später gelöscht | Im Test |
| Ereignisse (Outbox) | 30 Tage | Im Test |
| Sicherungen vor dem Start (nur SQLite) | 30 Tage | Im Test |
| Sicherungen des Servers | durch den Betrieb festzulegen | Offen |

## 3. Zugriffskonzept

**Status: OFFEN**

Rechte stehen in [ROLLEN-RECHTE.md](ROLLEN-RECHTE.md) und werden bei jedem Aufruf auf dem Server geprüft.

| Punkt | Umsetzung | Status |
| --- | --- | --- |
| Anmeldung | Passwort, zweiter Faktor für alle Rollen ausser Mitarbeitende | Im Test |
| Heikle Schritte | erneute Bestätigung (Konten, Zuordnungen, Impressum) | Im Test |
| Einsicht in Monate des Teams, Exporte | im Sicherheitsprotokoll | Im Test |
| Passkeys, OIDC der Schule, zwei Notfallkonten (G-05) | – | Offen |

## 4. Drittanbieter und KI-Dienste

**Status: OFFEN**

Die Anwendung sendet keine Daten an Dritte, lädt nichts von fremden Servern und nutzt keine KI-Dienste. KI kam nur beim
Programmieren zum Einsatz, mit erfundenen Daten. Offen: Vertrag mit dem Betreiber des Servers (G-03).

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
|       |       |           |        |
