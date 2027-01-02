# Datenschutz-Folgenabschätzung – Modul `time`

Entwurf nach der Vorlage aus EduKSX-Architektur
([Modulvorlage](https://github.com/MarkusKeller8200/EduKSX-Architektur/blob/main/docs/KONZEPT-MODULVORLAGE.md) 4.3), Pflicht nach
DB-Standard B10. Im Kanton Zürich gilt **zusätzlich** die Vorlage des Kantons; bei besonderen Risiken legt die Schule das Vorhaben der
bzw. dem Datenschutzbeauftragten zur **Vorabkontrolle** vor (#3). Arbeitshilfe, keine Rechtsberatung und keine Aussage, dass das Modul
datenschutzkonform ist.

Stand: 2026-12-24 · Modulversion: 0.1.0 · Erstellt von: Claude im Auftrag von Markus Keller · Geprüft durch
Fachperson: **offen**

**Status:** Entwurf 🟡 Im Test. Einschätzungen zu Risiko und Restrisiko sind Vorschläge und **ZU PRÜFEN**.

## 1. Vorhaben

Mitarbeitende einer Schule erfassen ihre Arbeitszeit mit dem Handy, beantragen Abwesenheiten und reichen den Monat ein. Vorgesetzte
entscheiden und visieren, die Schulverwaltung erhält die Monatssummen. Zweck ist die Zeiterfassung, nicht die Überwachung von
Leistung oder Verhalten. Zwecke, Daten und Empfänger stehen im [Verzeichnis der Bearbeitungen](DATENSCHUTZ-VERZEICHNIS.md).

## 2. Notwendigkeit und Verhältnismässigkeit

| Frage | Antwort | Status |
|---|---|---|
| Ist jede Datenkategorie nötig? Was wurde weggelassen? | Zeiten, Pensum und Art der Abwesenheit braucht der Saldo. Weggelassen: Diagnose, Standort auf dem Server, Foto, IP-Adresse bei der Buchung, Gerätemodell, alte Buchungen aus dem bisherigen System | Im Test |
| Gibt es eine mildere Lösung? | Schulverwaltung sieht nur Summen, Arbeit und Abwesenheit zusammen. Die Teamübersicht nennt den Grund nicht. Standort und Push sind freiwillig, Stempeln geht ohne beides und ohne privates Handy am Computer | Im Test |
| Wie lange werden die Daten aufbewahrt? | 60 Monate nach Ende des Jahres, danach bleibt nur der Saldo. Vorgabe nach ArGV 1 Art. 73, für öffentliches Personal ZU PRÜFEN (#17) | Offen |
| Werden Daten Minderjähriger bearbeitet? | nur, falls Lernende in Ausbildung angestellt sind; für sie gelten dieselben Regeln | Offen |

## 3. Risiken für die Betroffenen

| Nr. | Risiko | Wahrscheinlichkeit | Schwere | Massnahmen | Restrisiko | Status |
|---|---|---|---|---|---|---|
| R1 | Zugriff durch eine andere Schule | tief | hoch | eigene Installation je Schule, Filter in jeder Abfrage, Test mit zwei Schulen. Row-Level-Security erst bei gemeinsamer Datenbank (#20) | tief | Im Test |
| R2 | Zugriff mit gestohlenem Konto | mittel | mittel | Passkey, zweiter Faktor für Leitung und Verwaltung, kurze Sitzungen, Begrenzung der Versuche. Mit der Passkey-Pflicht (#30) öffnet nach der Frist kein Passwort allein ein Konto; bis dahin und ohne Pflicht sind Mitarbeitende ohne Passkey nur durch das Passwort geschützt | mittel | Im Test |
| R3 | Administration übernimmt ein Konto | mittel | hoch | Vier-Augen-Sperre von 7 Tagen zwischen Passwort und zweitem Faktor; die Rolle «Administration» erteilen zwei Personen; neu ernannte Administrator:innen warten 24 Stunden, bis sie Zugänge zurücksetzen, und 7 Tage, bis sie selbst jemanden bestätigen; der zweite Faktor wird mit Link per Mail und persönlichem Code zurückgesetzt, bei erhöhten Rechten nur mit zweiter Person und Meldung an eine Funktionsadresse; danach öffnet das Passwort allein nichts; Protokoll. Die Person erhält Meldungen zu Passwort, E-Mail und Faktor. Nach einem fremden Passwort-Link oder einer geänderten E-Mail lässt sich 7 Tage kein zweiter Faktor allein mit dem Passwort einrichten. **Bleibt möglich:** nach 7 Tagen auch durch eine einzelne Person, ein noch nie benutztes Konto, ein Konto ohne zweiten Faktor mit dem Passwort-Link, ein nach 7 Tagen zur Administration vorgeschlagenes, übernommenes Konto, wenn die zweite Person nicht nachfragt, zwei Personen gemeinsam. Mit der Passkey-Pflicht hilft der Passwort-Link allein nicht mehr; auch eine geänderte E-Mail nicht: Links gehen an die bisherige, bis die Person selbst mit ihrem zweiten Faktor oder eine andere Person der Administration die neue bestätigt (Auflage 55). Hat die Administration sich auf einem Konto ohne zweiten Faktor schon einen eigenen eingerichtet, kann sie damit auch die neue E-Mail bestätigen; die Übernahme bleibt dann bestehen, bis die Person sich meldet. Ohne Mailserver oder Funktionsadresse und ohne Pflicht kann eine einzelne Person nacheinander Passwort und zweiten Faktor eines gewöhnlichen Kontos ersetzen (Auflage 61). Während einer Ausnahme von der Pflicht gilt für nie benutzte Konten dasselbe wie ohne Pflicht. Ohne Mailserver fehlen Meldungen und zweite Person | mittel | Im Test |
| R4 | Schluss auf Krankheit oder Unfall | mittel | hoch | nur die Art, nie eine Diagnose; Schulverwaltung sieht Arbeit und Abwesenheit zusammen; Gerätesitzung und Sperrbildschirm nennen keinen Grund | tief | Im Test |
| R5 | Überwachung von Leistung oder Verhalten | mittel | mittel | keine Ranglisten, kein Standort auf dem Server, Einsicht in Monate des Teams wird protokolliert. Weisung und Gespräch mit den Mitarbeitenden (TIM-P-03) | mittel | Offen |
| R6 | Verlorenes Handy | mittel | tief | Gerätesitzung nur fürs Stempeln und den heutigen Tag, widerrufbar; Speicher ohne Namen | tief | Im Test |
| R7 | Datenabfluss über Exporte oder Protokolle | tief | mittel | Exporte nur mit Recht und protokolliert, Protokolle ohne Personendaten | tief | Im Test |
| R8 | Verlust oder Verfälschung | tief | mittel | Buchungen werden nie überschrieben, Änderungsverlauf. Sicherung und Test der Wiederherstellung fehlen (G-14) | mittel | Offen |
| R9 | Bekanntgabe ins Ausland | mittel | tief | Push nur auf Wunsch, Inhalt verschlüsselt und neutral. Passkeys lassen sich mit einem Sicherheitsschlüssel ohne Abgleich nutzen | tief | Offen |

## 4. Massnahmen und Nachweise

| Nachweis | Stand | Status |
|---|---|---|
| Unabhängige Prüfungen des Datenschutzes | P1 bis P5 vom 2026-12-24, [Register der Auflagen](DATENSCHUTZ-AUFLAGEN.md) | Im Test |
| Automatische Tests je Rolle und mit zwei Schulen, CodeQL, Prüfung der Abhängigkeiten | bei jedem Pull Request | Im Test |
| ASVS Stufe 2, Penetrationstest | fehlt (G-09) | Offen |
| Anleitung für Administration und Mitarbeitende | Seite «Hilfe»; Schulung fehlt (G-17) | In Arbeit |
| Ablauf bei Datenschutzverletzungen | fehlt | Offen |

## 5. Ergebnis

| Punkt | Vorschlag | Status |
|---|---|---|
| Restrisiko | für den Test mit erfundenen Daten tragbar; für den Echtbetrieb erst nach Klärung der offenen Punkte zu beurteilen | Offen |
| Vorabkontrolle | empfohlen, weil besonders schützenswerte Daten und eine Auswertung der Arbeitszeit zusammenkommen (#3) | Offen |
| Freigabe durch die verantwortliche Stelle | Name, Funktion und Datum durch die Schule | Offen |

## 6. Verlauf

- 2026-12-24: Entwurf angelegt.
