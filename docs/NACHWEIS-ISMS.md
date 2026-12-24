# Nachweis ISMS – Modul `time`

Entwurf für das ISMS der Schule (Leitfaden Informationssicherheit in Volksschulen) nach
[KONZEPT-DATENSCHUTZ-ZH](https://github.com/MarkusKeller8200/EduKSX-Architektur/blob/main/docs/KONZEPT-DATENSCHUTZ-ZH.md)
§6 (DZ5); Vorlage: Teil D von
[AUFTRAGSBEARBEITUNG-ZH.md](https://github.com/MarkusKeller8200/EduKSX-Architektur/blob/main/docs/vorlagen/AUFTRAGSBEARBEITUNG-ZH.md).
Arbeitshilfe, keine Rechtsberatung. Prüfung durch eine Fachperson: **offen**.

Stand: 2026-12-24 · Modulversion: 0.1.0 (nicht veröffentlicht) · Höchste Stufe Kanton ZH: vertraulich (ZU PRÜFEN) ·
Verantwortlich: Markus Keller (Modul), Schule (Betrieb) **offen**

Der Status gilt für den Teil des Moduls. Was Betrieb und Schule tun, ist vor dem Echtbetrieb zu klären.

| Anforderung | Erfüllt durch das Modul | Aufgabe des Betriebs | Aufgabe der Schule | Status |
| --- | --- | --- | --- | --- |
| Zugriffsschutz | Rollen und Rechte ([ROLLEN-RECHTE.md](ROLLEN-RECHTE.md)), Passkey oder zweiter Faktor für Leitung und Verwaltung, erneute Bestätigung vor heiklen Schritten | Härtung, HTTPS, Zugang zum Server begrenzen | Rollen zuweisen, Austritte melden, mindestens zwei Personen für die Administration | Im Test |
| Protokollierung | Sicherheitsprotokoll und Änderungsverlauf, Einsicht ins Team und Exporte | Aufbewahrung, Überwachung | Protokolle kontrollieren | Im Test |
| Datensicherung | Kopie vor jedem Start (SQLite), Ablauf in [DEPLOY.md](DEPLOY.md) | Sicherung verschlüsseln, Wiederherstellung testen | Ziele für Ausfall und Datenverlust festlegen | Offen |
| Löschung und Archiv | täglicher Löschlauf mit Warnung bei Ausfall | Fristen auch in Sicherungen umsetzen | Fristen bestätigen, Archivangebot klären | In Arbeit |
| Sichere Entwicklung | Tests, CodeQL, Prüfung der Abhängigkeiten, nur erfundene Daten | Aktualisierungen zeitnah einspielen | – | Im Test |
| Verfügbarkeit | Stempeln auch ohne Verbindung | Überwachung, Notfallplan | Ersatzverfahren auf Papier | In Arbeit |
| Vorfälle | Geräte und Sitzungen lassen sich sofort beenden | Meldeweg | Ansprechperson, Meldung an die Datenschutzstelle | Offen |
| Information der Mitarbeitenden | Seiten «Datenschutz» und «Hilfe» | – | Weisung, Hinweis zu gemeinsam genutzten Computern, Sicherheitsschlüssel statt privates Handy | Im Test |
