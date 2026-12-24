# EduKSX-Time – Projektstand

> Stand 2026-12-24: Alle vier Schritte des Konzepts sind umgesetzt und im Test, noch ohne Release. Als Nächstes kommen der Test
> durch Markus Keller und die offenen Entscheide TI5 bis TI7. Für den Echtbetrieb fehlen die Prüfpunkte in Kapitel 7 des Konzepts.

## Umgesetzt

| Bereich | Status | Anforderungen |
| --- | --- | --- |
| Stempeln, Verlauf, offline, installierbar | Im Test | TIM-F-01 bis 09, TIM-NF-01 bis 05 |
| Gerätesitzung mit kleinstem Recht | Im Test | TI4, TIM-NF-06 |
| Arbeitsmodell je Person | In Arbeit (Übernahme aus `staffing` fehlt) | TIM-F-10 |
| Abwesenheiten, Korrekturen, Monat, Ferien, Kalender | Im Test | TIM-F-11 bis 13, 15 |
| Monatsabschluss, Visum, Team | Im Test | TIM-F-14, 16 |
| Jahresarbeitszeit der Lehrpersonen | Im Test | TIM-F-17 |
| Docker, Skript fürs lokale Deployment | Im Test | – |

## Offen bzw. geplant

| Punkt | Status |
| --- | --- |
| Entscheide TI5 (NFC), TI6 (Historie), TI7 (vorgesetzte Person) | Offen |
| Werte ZU PRÜFEN: Pausenregel, Sollzeit, Aufbewahrung, Berufsauftrag | Offen |
| Passkeys und OIDC (G-05), Row-Level-Security (G-06) | Offen |
| Übernahme aus `staffing`, `planner`, `connect`; Visum mit `sign`; Zustellung an `flow` | Offen |
| Ausnahme zu AN5 in EduKSX-Architektur nachführen (TI4) | Offen |
| #1 Abgleich mit EduKSX-Architektur, #3 Vorabkontrolle | Offen |
| Nachprüfung der Auflagen 1–11 | Offen |

## Technik

- **Berechnung** `app/Time/`: `DayCalculator` rechnet einen Tag als reine Funktion, `TimeAccount` Monate und Saldo,
  `AnnualAccount` die Jahresarbeitszeit. Regeln gelten ab `valid_from`, eingereichte Monate sind eingefroren.
- **API** `routes/api.php`, Vertrag `openapi/time-v1.json`. Seiten in `routes/web.php` nutzen dieselben Dienste.
- **Stempel-App** `resources/js/stamping/`: IndexedDB-Warteschlange mit UUIDv7 je Buchung, gleiche ID heisst gleiche Buchung.
- **Datenbank:** SQLite oder PostgreSQL 18. Buchungen werden nie geändert, nur storniert.
- **Prüfen:** `composer ci:check`, `npm test`, `node scripts/barrierefreiheit.mjs <Adresse>`. Hilfebilder:
  `node scripts/hilfe-bilder.mjs`.
