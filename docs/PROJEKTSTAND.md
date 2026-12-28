# EduKSX-Time – Projektstand

> Stand 2026-12-24: Alle vier Schritte des Konzepts sind umgesetzt und im Test, noch ohne Release. Alle Entscheide TI1 bis TI7
> sind gefällt. Als Nächstes kommt der Test durch Markus Keller. Für den Echtbetrieb fehlen die Prüfpunkte in Kapitel 7 des Konzepts.

## Umgesetzt

| Bereich | Status | Anforderungen |
| --- | --- | --- |
| Stempeln, Verlauf, offline, installierbar | Im Test | TIM-F-01 bis 09, TIM-NF-01 bis 05 |
| Hinweise zur Mittagspause, auch bei geschlossener App (#25, #26) | Im Test | TIM-F-18 |
| Arbeitsorte mit Karte, Ankunft, Verlassen, automatischer Start (#27) | Im Test | TIM-F-19 |
| Gerätesitzung mit kleinstem Recht | Im Test | TI4, TIM-NF-06 |
| Passkeys, zweiter Faktor, Vier-Augen-Sperre beim Zurücksetzen (#15) | Im Test | AN13 in Teilen, TIM-NF-06 |
| NFC-Tag, Saldo und Ferien per CSV (#16) | Im Test | TI5, TI6 |
| Arbeitsmodell je Person | In Arbeit (Übernahme aus `staffing` fehlt) | TIM-F-10 |
| Abwesenheiten, Korrekturen, Monat, Ferien, Kalender | Im Test | TIM-F-11 bis 13, 15 |
| Monatsabschluss, Visum, Team | Im Test | TIM-F-14, 16 |
| Jahresarbeitszeit der Lehrpersonen | Im Test | TIM-F-17 |
| Docker, Skript fürs lokale Deployment | Im Test | – |
| Blueprint 0.17.0 und EduKSX-UI 0.18.0 (#33) | Im Test | – |

## Offen bzw. geplant

| Meilenstein | Issues | Status |
| --- | --- | --- |
| 0.1.0 – Grundgerüst und Stempeln | #1, #10 bis #14, #23 Hell und Dunkel: Test durch Markus Keller | Im Test |
| 0.1.0 – Grundgerüst und Stempeln | #3 Vorabkontrolle, #17 Personalrecht | Offen |
| 0.1.0 – Grundgerüst und Stempeln | #21 Auflagen und Nachweise: Entwürfe durch die Schule prüfen | Im Test |
| 0.2.0 – Passkeys und Anbindung | #29 native App mit Erkennung des Arbeitsorts im Hintergrund | Offen |
| 0.2.0 – Passkeys und Anbindung | #15 Passkeys, #16 NFC-Tag und CSV: Test durch Markus Keller | Im Test |
| 0.2.0 – Passkeys und Anbindung | #18, #19 Anbindung (braucht die anderen Module), #20 Row-Level-Security (braucht DB-E5) | Offen |

Ohne Issue in diesem Repository: Ausnahme zu AN5 (TI4) in EduKSX-Architektur nachführen (Offen); Standort und Push im Konzept
nachführen, [EduKSX-Architektur#424](https://github.com/MarkusKeller8200/EduKSX-Architektur/issues/424) (Offen).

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
