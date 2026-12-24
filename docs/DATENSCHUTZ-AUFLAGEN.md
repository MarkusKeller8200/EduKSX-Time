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

Urteile: «unbedenklich», «unbedenklich mit Auflagen» oder «nicht freigeben». Ein Urteil über einen Plan gilt nicht für
die Umsetzung.

**Nicht geprüft:** Hosting und Verträge, Rechtsgrundlage und Fristen im Personalrecht, Vorabkontrolle (Issue #3), die Behebung der
Befunde 1–11 (Nachprüfung ausstehend).

## Auflagen

| Nr. | Prüfung | Schwere | Kurztext | Fundstelle bzw. Umsetzung | Status |
| --- | ------- | ------- | -------- | ------------------------- | ------ |
| 1 | P1 | vor dem Echtbetrieb | Gerätesitzung und gespeicherter Stand verraten den Grund einer Abwesenheit; nach der Abmeldung blieb der Tag auf dem Gerät | Antwort aus `app/Http/Present.php` ohne Abwesenheiten, `resources/js/stamping/store.ts` löscht bei 401 | Im Test |
| 2 | P1 | vor dem Echtbetrieb | `docker/.env` und `docker/secrets/` könnten ins Image gelangen | `.dockerignore` | Im Test |
| 3 | P1 | vor dem Echtbetrieb | Vorgesetzte sehen Monate vor ihrer Zuordnung | `app/Time/Team.php`, Test in `MonthClosingTest` | Im Test |
| 4 | P1 | vor dem Echtbetrieb | Alte Zeiten liessen sich als frische Buchung senden, ohne Kennzeichen | `sent_at` ist Pflicht, Kennzeichen «später übertragen», Test in `StampingTest` | Im Test |
| 5 | P1 | vor dem Echtbetrieb | Löschlauf erfasst Konten Ausgetretener, alte Zuordnungen und Sicherungen nicht | `time:loeschfristen`, Test in `AdministrationTest` | Im Test |
| 6 | P1 | vor dem Echtbetrieb | Ausfall des Löschlaufs fällt nicht auf | Neustart in `docker/entrypoint.sh`, Warnung unter «System» | Im Test |
| 7 | P1 | vor dem Echtbetrieb | Schulverwaltung erhält mehr als die Monatssummen (Begründungen, Krankheit im Export) | Antwort nur mit Summen, CSV fasst Ist und Abwesenheit zusammen, Test in `AdministrationTest` | Im Test |
| 8 | P1 | Hinweis | Gerätesitzung konnte frühere Tage lesen | `StampingController::day` nur heute bzw. Tag der offenen Buchung | Im Test |
| 9 | P1 | Hinweis | Vorgesetzte zuordnen ohne erneute Bestätigung | `eduksx.step-up` auf der Zuordnung | Im Test |
| 10 | P1 | Hinweis | Zweiter Faktor in offener Sitzung ohne Passwort einrichtbar | aktuelles Passwort verlangt | Im Test |
| 11 | P1 | Hinweis | Export der eigenen Daten unvollständig | Kennzeichen und Storno im Export ergänzt | Im Test |

Schwere: blockierend (vor dem Merge), vor dem Echtbetrieb, Hinweis. Nummern werden nicht neu vergeben.
