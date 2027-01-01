# Betrieb – EduKSX-Time

## 1. Auf dem eigenen Rechner

Braucht Git und Docker (unter Windows Docker Desktop, gestartet).

| System | Aufruf |
| --- | --- |
| Windows | `scripts\deploy-lokal.cmd` doppelklicken |
| Linux, macOS, Git Bash | `bash scripts/deploy-lokal.sh` |

Das Skript arbeitet in einer eigenen Kopie (`%LOCALAPPDATA%\eduksx-time-docker` bzw. `~/.cache/eduksx-time-docker`). Ein
vorhandener Arbeitsordner bleibt unberührt. Schritte: `main` holen, Zweig zusammenführen, Image bauen, Container `eduksx-time`
ersetzen, auf die Bereitschaft warten. Startet der neue Container nicht, läuft danach wieder der vorherige.

| Option | Wirkung |
| --- | --- |
| `--nur-main` | nur `main`, ohne Zweig |
| `--zweig <name>` | anderer Zweig |
| `--push` | den Merge auch auf GitHub nach `main` übertragen; ohne diese Option ändert sich dort nichts |
| `--leer` | ohne erfundene Personen, mit eigener Datenbank |
| `--demo` | zurück zur Demo |
| `--port <nummer>` | anderer Port als 8180 |

Die Daten liegen in den Volumes `eduksx-time-demo` und `eduksx-time-daten` und bleiben bei jedem Aufruf erhalten.

### Zugänge der Demo

Alle Personen sind erfunden. Das Passwort ist überall `Muster-Stempeluhr-2027`.

| E-Mail | Rolle | Zweiter Faktor |
| --- | --- | --- |
| `lea.muster@schule.example` | Mitarbeitende | nein |
| `noah.beispiel@schule.example` | Mitarbeitende | nein |
| `mia.vorlage@schule.example` | Lehrperson mit Jahresarbeitszeit | nein |
| `sara.leitung@schule.example` | Schulverwaltung, vorgesetzt | ja |
| `admin@schule.example` | Administration | ja |

Den Code für den zweiten Faktor zeigt [`scripts/einmalpasswort-demo.html`](../scripts/einmalpasswort-demo.html): herunterladen und im
Browser öffnen, sie braucht kein Netz. Oder das Geheimnis `JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP` in einer Authenticator-App eintragen. Es gilt nur für die
Demo. Die Demo lässt sich mit `APP_ENV=production` nicht laden.

Installieren lässt sich die Stempel-App auf demselben Rechner über `http://localhost:8180`. Auf dem Handy verlangt der Browser
dafür HTTPS, also eine Adresse nach Kapitel 2.

## 2. Auf einem Server

[`docker/compose.yaml`](../docker/compose.yaml) startet EduKSX-Time mit PostgreSQL 18. Davor gehört ein Reverse Proxy mit HTTPS,
der `X-Forwarded-Proto` und `Host` weitergibt.

```bash
cd docker
mkdir -p secrets && openssl rand -hex 32 > secrets/db_password
cat > .env <<'ENDE'
APP_URL=https://zeit.schule.example
TIME_ORGANIZATION_NAME=Name der Schule
ENDE
docker compose up -d --build
docker compose exec app php artisan time:admin-anlegen
```

Der letzte Befehl gibt einen Link aus, unter dem die Administration ihr Passwort setzt. Weitere Konten entstehen in der
Anwendung unter «Konten». `docker/.env` und `docker/secrets/` sind von Git und vom Image ausgeschlossen.

**Passkeys** gehören zur Adresse der Anwendung. `APP_URL` muss genau der Adresse im Browser entsprechen, mit HTTPS; ohne HTTPS geht
es nur unter `http://localhost`. Ändert die Adresse später, müssen alle ihre Passkeys neu einrichten.

**Zweiter Faktor verloren:** Die Administration setzt ihn unter «Konten» zurück. Mit Mailserver und `EDUKSX_ACCOUNT_CONTACT` erhält die
Person einen Link per Mail und den Code dazu persönlich; bei erhöhten Rechten bestätigt eine zweite Person der Administration. Konten der
Administration nur auf dem Server und zu zweit: `docker compose exec app php artisan eduksx:zweiter-faktor <konto> --organisation=<schule> --auftrag=<nummer> --kuerzel=<kürzel>`.
Eine zweite Person führt innert 7 Tagen denselben Befehl mit ihrem eigenen Kürzel und `--bestaetigen` aus.
Beide Kennungen nennt `time:zweiten-faktor-zuruecksetzen` mit der E-Mail. Ohne Mailserver setzt dieser Befehl selbst zurück und gibt den Link aus,
auch für Schulverwaltung und Vorgesetzte.

**Weitere Administration:** Eine Person beantragt die Rolle unter «Konten», eine andere bestätigt sie. Sie muss die Rolle selbst seit 7 Tagen
haben. Fehlt diese zweite Person, erteilt `time:admin-anlegen <e-mail> "<name>"` die Rolle einem bestehenden Konto mit zweitem Faktor oder
legt ein neues an.

Ändert die Administration die E-Mail eines schon benutzten Kontos, gehen Links weiter an die bisherige, bis die Person oder eine andere Person
der Administration die neue bestätigt. Besteht das alte Postfach nicht mehr und kann niemand bestätigen: `time:email-bestaetigen <neue e-mail>`.
Bitte vorher persönlich oder mit einem Rückruf auf eine bekannte Nummer prüfen und den Auftrag von Hand festhalten.

**Aktualisieren:** neuen Stand holen, sichern, `docker compose up -d --build`. Die Migrationen laufen beim Start.

### Mailserver und Notfallkonten

Zwei Notfallkonten öffnen den Betriebsstand, wenn sich sonst niemand anmelden kann. Neue Konten der Administration entstehen auch dann nur mit
`time:admin-anlegen` auf dem Server. Meldungen gehen über den Mailserver der Schule. In `docker/.env`:

```bash
MAIL_MAILER=smtp
MAIL_HOST=mail.schule.example
MAIL_PORT=587
MAIL_USERNAME=zeit@schule.example
MAIL_FROM_ADDRESS=zeit@schule.example
MAIL_PASSWORD_FILE=/run/secrets/mail_password
EDUKSX_EMERGENCY_CONTACTS=leitung@schule.example,betrieb@schule.example
EDUKSX_ACCOUNT_CONTACT=leitung@schule.example
EDUKSX_COMMAND_CONTACT=betrieb@schule.example
```

Das Passwort liegt als Datei `docker/secrets/mail_password` und wird in `docker/compose.yaml` wie `db_password` eingetragen. Alle Kontakte sind
Funktionsadressen, keine persönlichen; `EDUKSX_ACCOUNT_CONTACT` erhält jedes Zurücksetzen eines zweiten Faktors. Danach je Konto, mit der Nummer des schriftlichen Auftrags:

```bash
docker compose exec app php artisan eduksx:notfallkonto anlegen 1 --auftrag=<nummer> --kuerzel=<kürzel>
docker compose exec app php artisan eduksx:notfallkonto anlegen 1 --auftrag=<nummer> --kuerzel=<kürzel der zweiten Person> --bestaetigen
```

Dasselbe für Konto 2. Die erste Person beantragt, eine zweite bestätigt innert 7 Tagen mit denselben Angaben. Das Kürzel hat 2 bis 8 Buchstaben oder
Ziffern und ist kein Name. Auch `zuruecksetzen` geht nur zu zweit; `sperren` und `entfernen` brauchen Auftrag und Kürzel einer Person.

Zugangsdaten erscheinen nur einmal. Passwort und Schlüssel getrennt und versiegelt hinterlegen; wer sie öffnen darf, legt die Schule fest. Weitere
Schritte: `status`, `zuruecksetzen`, `sperren`, `entfernen`. Den Stand zeigt auch die Seite «System».

Heikle Befehle brauchen die Nummer des Auftrags und das Kürzel der ausführenden Person. `EDUKSX_COMMAND_CONTACT` (sonst `EDUKSX_ACCOUNT_CONTACT`) ist nötig
und erhält jede Ausführung.

### Passkey-Pflicht

Alle Konten melden sich mit einem Passkey an; Notfallkonten sind ausgenommen. Nötig sind Mailserver, `EDUKSX_ACCOUNT_CONTACT`, beide Notfallkonten
und ein Konto der Administration, das sich schon mit Passkey angemeldet hat. **Ist alles bereit, schaltet der tägliche Lauf um 3.30 Uhr die Pflicht
ein.** Mit `EDUKSX_PASSKEY_REQUIRED=false` geschieht das nur von Hand unter «System». Beim Einschalten erhalten alle eine Mail.

| Zeitpunkt | Was gilt |
| --- | --- |
| bis 30 Tage danach, mit erhöhten Rechten 7 | Anmelden wie bisher, mit Hinweis |
| nach der Frist | Das Passwort führt nur noch zum Einrichten, mit Link per Mail oder mit dem schon vorher eingerichteten Code |
| 90 Tage nach der Frist | Konten ohne Passkey werden gesperrt. Nach dem Entsperren bitte «2FA zurücksetzen» |

Vorher klären: Wer braucht einen Sicherheitsschlüssel der Schule? Ausnahmen von höchstens 90 Tagen erteilt die Administration unter «Konten», nicht
für erhöhte Rechte. Wurde die E-Mail eines noch nie benutzten Kontos korrigiert, braucht es «2FA zurücksetzen» mit persönlichem Code.

Im Notfall schaltet der Server die Pflicht aus: `docker compose exec app php artisan eduksx:passkey-pflicht off --auftrag=<nummer> --kuerzel=<kürzel>`.
Eine zweite Person führt denselben Befehl mit ihrem Kürzel und `--bestaetigen` aus. Den Stand zeigt `eduksx:passkey-pflicht` ohne Angaben.

Links aus Mails tragen ihr Geheimnis im Pfad (`/konto/passkey-einrichten/…`, `/konto/zweiter-faktor/…`). Der Webserver im Container protokolliert sie
nicht; ein Reverse Proxy davor soll sie ebenfalls auslassen.

### Sicherung

| Was | Wie |
| --- | --- |
| Datenbank | `docker compose exec -T postgres pg_dump -U time -Fc time > time.dump` |
| Schlüssel und Dateien | Volume `daten`, darin `storage/app/.app_key` und `storage/app/private/web-push.json` |

Ohne den Schlüssel sind die Geheimnisse der zweiten Faktoren nicht lesbar. Beides getrennt, verschlüsselt und in der Schweiz
aufbewahren. Mit SQLite (lokal) legt der Container vor jedem Start eine Kopie unter `storage/app/backups` an; es bleiben zehn, und
nach 30 Tagen löscht sie der tägliche Löschlauf.

### Regelmässige Aufgaben

Der Container führt sie selbst aus. In Produktion sind Hinweise bei geschlossener App ausgeschaltet, bis die Schule die Bekanntgabe ins Ausland und
die Freiwilligkeit geklärt hat (KONZEPT-PLATTFORM 4.2); `TIME_PUSH=true` schaltet sie ein, auf einem Testserver sofort.
`time:mittagshinweise` läuft werktags über Mittag jede Minute und sendet die Hinweise an
Personen, die sie eingeschaltet haben. Dafür braucht der Server HTTPS nach aussen zu `fcm.googleapis.com`,
`*.push.apple.com` und `*.push.services.mozilla.com`, und die Stempel-App muss über HTTPS laufen. Fehlt der Schlüssel
`web-push.json`, entsteht beim Start ein neuer; danach schaltet jede Person die Hinweise einmal neu ein.

Die Warteschlange für Mails läuft jede Minute im selben Planer mit. Mit `TIME_SCHEDULER=false` muss der Betrieb `schedule:run` selbst jede Minute
starten, sonst gehen keine Meldungen hinaus.

`time:loeschfristen` löscht täglich, was die Frist überschritten hat; der letzte Lauf steht
unter «System».

## 3. Störungen

| Zeichen | Abhilfe |
| --- | --- |
| «Port belegt» | `--port 8190` anhängen |
| «Konflikt» beim Zusammenführen | nichts wurde verändert; Zweig auf GitHub mit `main` abgleichen oder `--nur-main` |
| Container startet nicht | `docker logs eduksx-time` |
| Handy mit zweitem Faktor verloren | `docker exec -it eduksx-time php artisan time:zweiten-faktor-zuruecksetzen` |
