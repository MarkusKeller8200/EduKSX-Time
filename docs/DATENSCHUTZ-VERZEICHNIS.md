# Verzeichnis der Bearbeitungen – Modul `time`

Entwurf nach der Vorlage aus EduKSX-Architektur
([Modulvorlage](https://github.com/MarkusKeller8200/EduKSX-Architektur/blob/main/docs/KONZEPT-MODULVORLAGE.md) 4.3). Grundlage:
DB-Standard B7–B9, API-Standard C9. Arbeitshilfe, keine Rechtsberatung. Zweck, Empfänger und Fristen je Tabelle stehen auch im Code
(`app/Data/TimeTables.php`).

Stand: 2026-12-24 · Modulversion: 0.1.0 · Verantwortlich (Modul): Markus Keller · Geprüft durch Fachperson:
**offen**

**Status:** Entwurf 🟡 Im Test. Felder mit «ZU PRÜFEN» füllt die Schule aus.

## 1. Angaben zum Modul

| Feld | Inhalt | Status |
|---|---|---|
| Modul (Schlüssel, Marketingname) | `time`, EduKSX-Time | Im Test |
| Betriebsart | isoliert: eine Installation je Schule | Im Test |
| Verantwortliche (Datenherrschaft) | die Schule bzw. Gemeinde als öffentliches Organ | Im Test |
| Auftragsbearbeitungsvertrag | ZU PRÜFEN (G-03) | Offen |
| Anwendbares Recht | IDG Kanton Zürich | Im Test |
| Höchste Datenklasse | besonders schützenswert (Art der Abwesenheit: Krankheit, Unfall) | Im Test |
| Folgenabschätzung nötig? | ja, siehe [Folgenabschätzung](DATENSCHUTZ-FOLGENABSCHAETZUNG.md) | Im Test |
| Datenort | ZU PRÜFEN: Hosting und Sicherungen in der Schweiz | Offen |

## 2. Bearbeitungen

| Zweck | Rechtsgrundlage | Betroffene | Datenkategorien | Tabellen | Schnittstelle | Empfänger | Löschfrist | Status |
|---|---|---|---|---|---|---|---|---|
| Arbeitszeit erfassen, Saldo berechnen, Monat visieren | Personalrecht der Trägerschaft, Arbeitsgesetz (ZU PRÜFEN) | Mitarbeitende | Buchungen, Korrekturen, Pensum, Saldo | `bookings`, `booking_corrections`, `work_schedules`, `balance_adjustments`, `month_closings` | `/me/bookings`, `/me/month-closings`, `/org/work-schedules`, `/org/opening-imports` | eigene Person, vorgesetzte Person; Schulverwaltung nur Monatssummen | 60 Monate nach Ende des Jahres (ZU PRÜFEN) | Im Test |
| Abwesenheiten bewilligen, Ferien führen | wie oben | Mitarbeitende | Art und Dauer, nie eine Diagnose (**besonders schützenswert**) | `absences`, `vacation_entitlements` | `/me/absences`, `/org/absences`, `/org/vacation-entitlements` | eigene Person, vorgesetzte Person; Schulverwaltung nur Summen | wie oben | Im Test |
| Jahresarbeitszeit der Lehrpersonen | Berufsauftrag Kanton Zürich (ZU PRÜFEN) | Lehrpersonen | Stunden je Bereich | `annual_plans`, `annual_work_entries` | `/me/annual-entries`, `/org/annual-plans` | eigene Person | wie oben | Im Test |
| Anmelden, Rechte, Geräte | Informationssicherheit nach IDG | alle Konten | Name, E-Mail, bisherige E-Mail bis zur Bestätigung der neuen, Rolle, Passkeys, Gerätesitzungen, Zuordnungen | `users`, `auth_passkeys`, `account_recoveries`, `account_factor_resets`, `account_passkey_states`, `account_passkey_links`, `admin_requests`, `device_sessions`, `supervisor_assignments` | `/org/users`, `/me/devices`, Seite «Konto» | Administration; Passkeys nur die eigene Person | mit dem Konto; Geräte 30 Tage nach Ablauf, Eingriffe in Zugänge (`account_recoveries`) nach 7 Tagen, Vorgänge zum Zurücksetzen (`account_factor_resets`) 30 Tage nach dem Abschluss, Anträge auf Administration (`admin_requests`) nach 7 Tagen, Links zum Einrichten 60 Minuten gültig, Ausnahmen und Sperren zur Passkey-Pflicht (`account_passkey_states`, ohne Grund) bis ein Passkey eingerichtet ist, sonst mit dem Konto | Im Test |
| Sicherheitsprotokoll | Informationssicherheit nach IDG | alle Konten | Ereignis, Zeitpunkt, Kennung | `security_events` | – | Administration, Betrieb | nach `eduksx/core`: Anmeldung 1 Jahr, Rechte 5 Jahre | Im Test |
| Heikle Befehle auf dem Server | Informationssicherheit nach IDG | Konten der Administration, Notfallkonten, ausführende Personen | Befehl, Kennung des Kontos, Auftragsnummer, Kürzel | `command_requests` | – | Betrieb | offene Anträge höchstens 7 Tage, der Nachweis steht im Sicherheitsprotokoll | Im Test |
| Mittagshinweise bei geschlossener App | freiwillig, von der Person eingeschaltet (ZU PRÜFEN) | Mitarbeitende | Push-Adresse, Beginn und Dauer der Pause | `push_subscriptions` | `/me/push-subscription` | Push-Dienst des Browsers | bis zum Ausschalten | Im Test |

## 3. Bekanntgaben und Unterauftragnehmer

| Empfänger | Zweck | Daten | Ort | Grundlage bzw. Vertrag | Status |
|---|---|---|---|---|---|
| Betreiber des Servers | Betrieb, Sicherung | alle | ZU PRÜFEN (Schweiz) | Auftragsbearbeitungsvertrag | Offen |
| Lohnstelle | Lohn | Monatssummen als CSV auf Abruf | Trägerschaft | ZU PRÜFEN | Offen |
| Push-Dienste (Apple, Google, Mozilla) | Mittagshinweis | Adresse des Geräts und Zeitpunkt, Inhalt verschlüsselt | auch Ausland | freiwillig; ZU PRÜFEN | Offen |

Ein Passkey, den das Gerät abgleicht, liegt beim Anbieter des Geräts. Die Schule gibt dabei nichts bekannt, die Seite
«Datenschutz» weist darauf hin.

## 4. Technische und organisatorische Massnahmen

| Massnahme | Umsetzung | Status |
|---|---|---|
| Trennung der Schulen | eine Installation je Schule; dazu Filter in jeder Abfrage, Test mit zwei Schulen über alle Fachtabellen | Im Test |
| Zugriff | Rechte bei jedem Aufruf auf dem Server, zweiter Faktor für Leitung und Verwaltung, Vier-Augen-Sperre beim Zurücksetzen | Im Test |
| Protokolle | Änderungsverlauf der Fachtabellen, Sicherheitsprotokoll mit Einsicht ins Team und Exporten | Im Test |
| Sicherung und Wiederherstellung | Ablauf in [DEPLOY.md](DEPLOY.md); RPO, RTO und Test ZU PRÜFEN (G-14) | Offen |
| Entwicklung und Test | nur erfundene Daten | Im Test |

## 5. Rechte der Betroffenen

| Recht | Umsetzung im Modul | Status |
|---|---|---|
| Auskunft, Datenherausgabe | «Konto» › «Meine Daten» bzw. `GET /api/v1/me/export` | Im Test |
| Berichtigung | Korrekturantrag für Buchungen, sonst Schulverwaltung | Im Test |
| Löschung | täglicher Löschlauf nach Frist, Konten Ausgetretener danach | Im Test |
| Einschränkung | Konto sperren; ein Merkmal je Person nach DB B13 fehlt | Offen |

## 6. Verlauf

- 2026-12-24: Entwurf angelegt.
