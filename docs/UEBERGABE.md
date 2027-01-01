# Übergabe an einen neuen Chat – EduKSX-Time

Stand: **2026-12-28** – Version 0.1.0 freigegeben, erstes Release.
[PROJEKTSTAND.md](PROJEKTSTAND.md) (aktuell), [PROJEKTSTAND-ARCHIV.md](PROJEKTSTAND-ARCHIV.md) (Verlauf), Konzepte in
`docs/KONZEPT-*.md`. Bei jeder Übergabe nachführen, spätestens wenn in einem Chat oder Thread alles erledigt ist –
danach wird er geschlossen.

## Start nächster Chat (Übergabe 2026-12-28)

**Zuerst lesen:** CLAUDE.md → AGENTS.md → dieser Abschnitt → PROJEKTSTAND.md → [KONZEPT-TIME.md](KONZEPT-TIME.md) Kapitel 6.

**Stand Code und CI**

- `main` enthält das ganze Modul (#4).
- Erstes Release ist 0.1.0 (Freigabe Markus Keller im Chat, 2026-12-28). Das nächste nur auf ausdrückliche Freigabe.
- Prüfen: `composer ci:check` und `npm test`, je unter einer Minute.
- Neue Versionen von `eduksx/core` schlägt Dependabot als eigenen Pull Request ohne Wartezeit vor (#47). Vor dem Merge Brüche und
  Migrationen in den Versionshinweisen prüfen. Status: Im Test.
- `eduksx/core` 0.19.0: Die Brüche aus 0.15.0 und 0.17.0 sind angepasst (`FactorResets`, Seite «Konten», Befehle). Status: Im Test. Der Rest aus #46
  ist Offen: Prüfweg auch bei Adresse, Passwort-Link, Link für den zweiten Faktor und Entsperren, `AccountRank`, Konto-ID bei `LoginThrottle::hit()`,
  Manifest und `assertRouteMatrix()`.

**Offene Issues und ihr Status**

Siehe [PROJEKTSTAND.md](PROJEKTSTAND.md) › «Offen bzw. geplant». Alle offenen Issues gehören zu 0.2.0.
#35 sammelt, was vor dem Echtbetrieb noch zu prüfen ist: echte Handys, Nachprüfung der Auflagen 20 und 31 bis 35, Nachweise.
#3 und #17 klärt die Schule. #18 und #19 brauchen die anderen Module, #20 den Entscheid DB-E5 in EduKSX-Architektur.

**Aufgaben für die nächste Version**

- #3, #6, #17 bis #20, #29, #30, #32 und #35, dazu die Pull Requests #7 und #8, siehe [PROJEKTSTAND.md](PROJEKTSTAND.md).
- Erledigt (2026-12-24): GitHub Pages läuft, «Einstellungen anwenden» lief ohne Fehler, und alle Einstellungen «von Hand» samt
  `startseite` sind im Auftrag von Markus Keller gesetzt und in `[konformitaet] von_hand_erledigt` eingetragen.

**Abgelegte Dateien aus Chats:** keine

**Hinweise für die Arbeit**

- Demo mit erfundenen Personen: `bash scripts/deploy-lokal.sh`, Zugänge in [DEPLOY.md](DEPLOY.md).
- `public/hilfe` darf nicht entstehen, der Ordner verdeckt die Seite `/hilfe`. Bilder liegen in `public/bilder/hilfe`.
- Jede neue Seite gehört in die Sitemap, sonst schlägt `SitemapTest` fehl.
- Push sendet nur an Apple, Google und Mozilla (`config/time.php` › `push`). Edge nutzt Microsoft und ist nicht freigegeben.
- Ändert ein Recht, `php artisan eduksx:rollen-rechte` ausführen und `x-eduksx-ability` in der OpenAPI nachführen.

**Arbeitsregeln** (siehe AGENTS.md)

- Jedes Thema aus dem Chat → Issue mit Testliste; Status `_1 bereit` → `_2 in Arbeit` → `_3 Beta-Test`.
- Verbesserungen aus dem Test nur als Issue anlegen; umsetzen erst nach Freigabe.
- Releases nur nach ausdrücklicher Freigabe; `VERSION`, Tags und Releases nicht anfassen.
- Löschen nur nach Rückfrage.

## Sitzungen

Neueste oben. Je Sitzung: Datum und Zeit, Thema, umgesetzte Issues, Entscheide (mit Datum), Offenes. Ältere Sitzungen
gelegentlich gekürzt nach `PROJEKTSTAND-ARCHIV.md` verschieben.

### Sitzung 2027-01-01 – Geänderte E-Mail und Prüfweg

- Umgesetzt aus #38: `app/Auth/AddressChange.php` hält die bisherige E-Mail, bis die neue bestätigt ist; `User::trustedEmail()` gilt für jeden Link.
- Umgesetzt aus #46: Prüfweg (`check`) vor Passwort-Link, 2FA-Link, neuer E-Mail und Entsperren; `RouteMatrixTest` verlangt für jede neue Route
  einen Eintrag. `operator_role` und `grant_ability` entfallen: Time hat keine Plattformrollen.
- Auflagen 61 bis 63. Offen: 61 (Mailserver vor dem Echtbetrieb), Präzisierung zu ZF5 und PP6 in EduKSX-Architektur, Test mit echtem Mailserver.

### Sitzung 2026-12-31 – Passkey-Pflicht

- Umgesetzt aus #30, auf `eduksx/core` 0.19.0: Passkey-Pflicht nach PP1 bis PP11 (`app/Auth/PasskeyDuty.php`, `PasskeySetupController.php`,
  `ManagedUsers.php`), Ausnahmen unter «Konten», Schalter unter «System». Auflagen 40 und 52 bis 60.
- Die Pflicht rechnet der Core; das Modul fragt nur `PasskeyDuty`. Ein Passkey von vor der Pflicht zählt erst nach der ersten Anmeldung damit.
- `users.role_changed_at` hält den Wechsel der Rechte getrennt von Sperren: Entsperren macht ein Konto nicht privilegiert.
- Offen: Test mit echten Geräten und echtem Mailserver.

### Sitzung 2026-12-31 – Zweite Person für die Administration

- Umgesetzt aus #30: Antrag und Bestätigung für die Rolle «Administration» (`app/Auth/AdminRequests.php`), Befehl `time:admin-anlegen` erteilt sie
  auch bestehenden Konten. Auflagen 49 bis 51.
- Offen aus #30: Passkey-Pflicht mit Auflage 40, siehe Sitzung oben.

### Sitzung 2026-12-28 – Zweiten Faktor zurücksetzen

- Umgesetzt aus #30: Zurücksetzen mit Mail, persönlichem Code und zweiter Person (`app/Auth/FactorResets.php`, `ManagedUsers.php`), Meldungen
  an die Person (`app/Mail/AccountNotice.php`), Auflagen 39 und 41. Auflage 40 bleibt bis zur Passkey-Pflicht offen.
- Beides braucht Mailserver und `EDUKSX_ACCOUNT_CONTACT`. Ohne sie bleibt der persönliche Link, erhöhte Rechte nur auf dem Server.
- Massgebend ist `users.factor_link_required_at`, nicht `AccountManagement::mustUseLink`: Auch der Befehl des Moduls setzt zurück.
- Entscheid 2026-12-28 (Kachel): Passkey-Pflicht im Core vorziehen ([EduKSX-Core#424](https://github.com/MarkusKeller8200/EduKSX-Core/issues/424)); 0.2.0 wartet darauf.
- Nicht getestet: echter Mailserver.

### Sitzung 2026-12-28 – Notfallkonten

- Umgesetzt aus #30: `eduksx/core` 0.13.0, zwei Notfallkonten (`app/Auth/Accounts.php`), Mailversand über den Planer.
- Offen aus #30: Auflagen 39 bis 41, Meldungen und zweite Person beim Zurücksetzen (`Accounts\AccountManagement` des Core), Passkey-Pflicht.
- Nicht getestet: echter Mailserver.

### Sitzung 2026-12-28 – Gerätesitzung und Nachprüfung Datenschutz

- Umgesetzt: #32 (Höchstdauer 12 Monate, Push in Produktion aus, Konzept nachgeführt); aus #35 die Nachprüfung P6 mit den
  Auflagen 36 bis 38.
- Entscheide 2026-12-28 (Kacheln): Gerätesitzung höchstens 12 Monate; zu #30 Passkey-Pflicht nach PP1 und PP10, zwei Notfallkonten
  mit `eduksx/core` 0.13.0, Meldungen über den Mailserver der Schule.
- Die Passkey-Pflicht für lokale Konten fehlt im Core noch ([EduKSX-Core#424](https://github.com/MarkusKeller8200/EduKSX-Core/issues/424)).
- Offen: #30; Abweichungen in [EduKSX-Architektur#474](https://github.com/MarkusKeller8200/EduKSX-Architektur/issues/474).

### Sitzung 2026-12-28 – Version 0.1.0

- Entscheid 2026-12-28 (Auftrag im Chat): 0.1.0 veröffentlichen, Issues im Test abhaken und schliessen, offene nach 0.2.0.
- Geschlossen in 0.1.0: #1, #10 bis #16, #21, #23, #25 bis #27. Punkte ohne Nachweis im Repository stehen in #35.
- Offen: #35 vor dem Echtbetrieb.

### Sitzung 2026-12-28 – Blueprint 0.17.0 und EduKSX-UI 0.18.0

- Umgesetzt: #33, Blueprint von 0.17.0-beta.1 und EduKSX-UI von 0.13.0 angehoben, «Übernahme nötig» umgesetzt.
- Nur der Stil Klassisch ist wählbar (`app-tools.tsx`). Campus, Bühne und Clay brauchen die Schrift Space Grotesk als neue Abhängigkeit.
- Das Skript in `partials/app-head.blade.php` ist eine Kopie von `colorSchemeInitScript()`; bei jedem Update von EduKSX-UI vergleichen.
- Offen: Test durch Markus Keller.

### Sitzung 2026-12-24 – Passkeys, NFC-Tag, Übernahme per CSV

- Umgesetzt: #15 Passkeys mit `Auth\Passkeys` aus `eduksx/core`, #16 NFC-Tag und CSV, #21 Entwürfe, zu #20 ein Test mit zwei Schulen.
- Entscheide 2026-12-24 (Kacheln): TI5 einfacher Tag, TI6 Saldo und Ferien als CSV, TI7 Zuordnung je Person.
- Datenschutz: Plan (P3) und Umsetzung (P4, P5) unabhängig geprüft, Auflagen 18 bis 35 im Register.
- Passkeys hängen an der Adresse: `APP_URL` muss stimmen, sonst HTTPS. Die Links der Administration verlieren ihre Gültigkeit mit
  jedem weiteren Eingriff ins Konto.
- Offen: Test auf echten Geräten, Abweichungen von KONZEPT-ANMELDUNG in EduKSX-Architektur nachführen, Passkey-Pflicht (#30).

### Sitzung 2026-12-24 – Mittagshinweise, Push und Arbeitsorte

- Umgesetzt: #25 Hinweise zur Mittagspause, #26 Push bei geschlossener App, #27 Arbeitsorte mit Ankunft und Verlassen.
- Entscheide 2026-12-24: Push mit neutralem Text (Kachel); Standort nur auf dem Gerät, native App später (Chat).
- `eduksx/core` sperrt den Standort mit `Permissions-Policy: geolocation=()`; `AllowGeolocation` öffnet ihn nur für die Stempel-App
  und die Seite «Arbeitsorte».
- Offen: Test auf echten Handys (Push braucht HTTPS), Kartenbilder von swisstopo im echten Netz, #29 native App,
  [EduKSX-Architektur#424](https://github.com/MarkusKeller8200/EduKSX-Architektur/issues/424).

### Sitzung 2026-12-24 – Modul aufgebaut

- Blueprint angewendet, Schritte 1 bis 4 des Konzepts umgesetzt, Docker und Skript fürs lokale Deployment.
- Unabhängige Datenschutzprüfung: 11 Befunde, behoben, Nachprüfung offen.
- Offen: siehe oben.

## Entscheide

Beschlüsse mit Datum, damit sie nicht erneut diskutiert werden («Entscheid JJJJ-MM-TT: …»). Dauerhafte Regeln
gehören zusätzlich in AGENTS.md.

- Entscheid 2026-12-24 (Auftrag im Chat): alle Themen des Konzepts umsetzen.
- Entscheid 2026-12-24 (Kachel): TI3 und TI4, siehe Konzept.
