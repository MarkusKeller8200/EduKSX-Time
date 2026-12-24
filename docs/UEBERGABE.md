# Übergabe an einen neuen Chat – EduKSX-Time

Stand: **2026-12-24** – Modul nach dem Konzept umgesetzt, erster Pull Request, noch kein Release.
[PROJEKTSTAND.md](PROJEKTSTAND.md) (aktuell), [PROJEKTSTAND-ARCHIV.md](PROJEKTSTAND-ARCHIV.md) (Verlauf), Konzepte in
`docs/KONZEPT-*.md`. Bei jeder Übergabe nachführen, spätestens wenn in einem Chat oder Thread alles erledigt ist –
danach wird er geschlossen.

## Start nächster Chat (Übergabe 2026-12-24)

**Zuerst lesen:** CLAUDE.md → AGENTS.md → dieser Abschnitt → PROJEKTSTAND.md → [KONZEPT-TIME.md](KONZEPT-TIME.md) Kapitel 6.

**Stand Code und CI**

- Zweig `claude/project-thread-fht033` mit dem ganzen Modul; nach dem Merge gilt `main`.
- Noch kein Release. Das erste (0.1.0) nur auf ausdrückliche Freigabe.
- Prüfen: `composer ci:check` und `npm test`, je unter einer Minute.

**Offene Issues und ihr Status**

| Issue | Inhalt | Status |
| --- | --- | --- |
| #1 | Abgleich mit EduKSX-Architektur | Offen |
| #3 | Datenschutz: Vorabkontrolle klären | Offen |

**Aufgaben für die nächste Version**

- Die offenen Punkte aus [PROJEKTSTAND.md](PROJEKTSTAND.md), als Issue mit `triage` nach dem Test.
- Nach dem Merge: Probelauf des Workflows «Einstellungen anwenden».
- «Include in the home page» prüfen, sobald GitHub Pages läuft, danach `startseite` in `[konformitaet] von_hand_erledigt`
  ergänzen. Die übrigen Einstellungen «von Hand» sind im Auftrag von Markus Keller gesetzt und eingetragen (2026-12-24).

**Abgelegte Dateien aus Chats:** keine

**Hinweise für die Arbeit**

- Demo mit erfundenen Personen: `bash scripts/deploy-lokal.sh`, Zugänge in [DEPLOY.md](DEPLOY.md).
- `public/hilfe` darf nicht entstehen, der Ordner verdeckt die Seite `/hilfe`. Bilder liegen in `public/bilder/hilfe`.
- Jede neue Seite gehört in die Sitemap, sonst schlägt `SitemapTest` fehl.
- Ändert ein Recht, `php artisan eduksx:rollen-rechte` ausführen und `x-eduksx-ability` in der OpenAPI nachführen.

**Arbeitsregeln** (siehe AGENTS.md)

- Jedes Thema aus dem Chat → Issue mit Testliste; Status `_1 bereit` → `_2 in Arbeit` → `_3 Beta-Test`.
- Verbesserungen aus dem Test nur als Issue anlegen; umsetzen erst nach Freigabe.
- Releases nur nach ausdrücklicher Freigabe; `VERSION`, Tags und Releases nicht anfassen.
- Löschen nur nach Rückfrage.

## Sitzungen

Neueste oben. Je Sitzung: Datum und Zeit, Thema, umgesetzte Issues, Entscheide (mit Datum), Offenes. Ältere Sitzungen
gelegentlich gekürzt nach `PROJEKTSTAND-ARCHIV.md` verschieben.

### Sitzung 2026-12-24 – Modul aufgebaut

- Blueprint angewendet, Schritte 1 bis 4 des Konzepts umgesetzt, Docker und Skript fürs lokale Deployment.
- Unabhängige Datenschutzprüfung: 11 Befunde, behoben, Nachprüfung offen.
- Offen: siehe oben.

## Entscheide

Beschlüsse mit Datum, damit sie nicht erneut diskutiert werden («Entscheid JJJJ-MM-TT: …»). Dauerhafte Regeln
gehören zusätzlich in AGENTS.md.

- Entscheid 2026-12-24 (Auftrag im Chat): alle Themen des Konzepts umsetzen.
- Entscheid 2026-12-24 (Kachel): TI3 und TI4, siehe Konzept.
