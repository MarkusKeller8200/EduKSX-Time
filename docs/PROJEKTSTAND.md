# EduKSX-Time – Projektstand

> Stand 2026-12-28: Version 0.1.0 enthält alle vier Schritte des Konzepts. Alle Entscheide TI1 bis TI7 sind gefällt. Vor dem
> Echtbetrieb fehlen der Test auf echten Handys und die Nachprüfung zum Datenschutz (#35) sowie die Prüfpunkte in Kapitel 7 des
> Konzepts.

## Umgesetzt

| Bereich | Status | Anforderungen |
| --- | --- | --- |
| Stempeln, Verlauf, offline, installierbar | 🟢 Erledigt | TIM-F-01 bis 09, TIM-NF-01 bis 05 |
| Hinweise zur Mittagspause, auch bei geschlossener App (#25, #26) | 🟢 Erledigt | TIM-F-18 |
| Arbeitsorte mit Karte, Ankunft, Verlassen, automatischer Start (#27) | 🟢 Erledigt | TIM-F-19 |
| Gerätesitzung mit kleinstem Recht | 🟢 Erledigt | TI4, TIM-NF-06 |
| Passkeys, zweiter Faktor, Vier-Augen-Sperre beim Zurücksetzen (#15) | 🟢 Erledigt | AN13 in Teilen, TIM-NF-06 |
| NFC-Tag, Saldo und Ferien per CSV (#16) | 🟢 Erledigt | TI5, TI6 |
| Arbeitsmodell je Person | In Arbeit (Übernahme aus `staffing` fehlt) | TIM-F-10 |
| Abwesenheiten, Korrekturen, Monat, Ferien, Kalender | 🟢 Erledigt | TIM-F-11 bis 13, 15 |
| Monatsabschluss, Visum, Team | 🟢 Erledigt | TIM-F-14, 16 |
| Jahresarbeitszeit der Lehrpersonen | 🟢 Erledigt | TIM-F-17 |
| Docker, Skript fürs lokale Deployment | 🟢 Erledigt | – |
| Blueprint 0.17.0 und EduKSX-UI 0.18.0 (#33) | 🟢 Erledigt | – |

## Offen bzw. geplant

| Meilenstein | Issues | Status |
| --- | --- | --- |
| 0.2.0 – Passkeys und Anbindung | #35 Test auf echten Handys, Nachprüfung Datenschutz, Nachweise durch die Schule | Offen |
| 0.2.0 – Passkeys und Anbindung | #3 Vorabkontrolle, #17 Personalrecht | Offen |
| 0.2.0 – Passkeys und Anbindung | #20 Row-Level-Security (braucht DB-E5) | In Arbeit |
| 0.2.0 – Passkeys und Anbindung | #18, #19 Anbindung (braucht die anderen Module) | Offen |
| 0.2.0 – Passkeys und Anbindung | #30 Notfallkonten, Meldungen, zweite Person beim Zurücksetzen und beim Erteilen der Administration sowie Passkey-Pflicht mit `eduksx/core` 0.19.0 umgesetzt; #38 bestätigte E-Mail und #46 Prüfweg und Testmatrix je Route umgesetzt | Im Test |
| 0.2.0 – Passkeys und Anbindung | #32 Höchstdauer der Gerätesitzung, Konzept nachgeführt | Im Test |
| 0.2.0 – Passkeys und Anbindung | #29 native App mit Erkennung des Arbeitsorts im Hintergrund | Offen |
| 0.2.0 – Passkeys und Anbindung | #6 Fremdkomponenten, Pull Requests #7 und #8 | Offen |

In EduKSX-Architektur: Entscheide und Abweichungen des Moduls nachführen,
[EduKSX-Architektur#474](https://github.com/MarkusKeller8200/EduKSX-Architektur/issues/474) (Offen).

## Technik

- **Berechnung** `app/Time/`: `DayCalculator` rechnet einen Tag als reine Funktion, `TimeAccount` Monate und Saldo,
  `AnnualAccount` die Jahresarbeitszeit. Regeln gelten ab `valid_from`, eingereichte Monate sind eingefroren.
- **API** `routes/api.php`, Vertrag `openapi/time-v1.json`. Seiten in `routes/web.php` nutzen dieselben Dienste.
- **Stempel-App** `resources/js/stamping/`: IndexedDB-Warteschlange mit UUIDv7 je Buchung, gleiche ID heisst gleiche Buchung.
- **Hinweise** `reminders.ts`, `places.ts` entscheiden als reine Funktionen, `app/Push/` sendet Mittagshinweise bei geschlossener
  App. Gleiche Beispiele für Server und App in `tests/fixtures/lunch-hints.json`.
- **Datenbank:** SQLite oder PostgreSQL 18. Buchungen werden nie geändert, nur storniert.
- **Prüfen:** `composer ci:check`, `npm test`, `node scripts/barrierefreiheit.mjs <Adresse>`. Hilfebilder:
  `node scripts/hilfe-bilder.mjs`.
