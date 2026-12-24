# EduKSX-Time

Zeiterfassung für Schulen. Teil der EduKSX-Plattform.

Arbeitszeit mit dem Handy erfassen: kommen, Pause, gehen. Soll, Ist und Saldo auf einen Blick, auch ohne Netz. Dazu
Abwesenheiten, Korrekturen, Monatsabschluss mit Visum, Teamübersicht und die Jahresarbeitszeit der Lehrpersonen.

**Stand:** Alle Anforderungen des Konzepts sind umgesetzt und im Test, siehe [Projektstand](docs/PROJEKTSTAND.md). Noch nicht
für den Echtbetrieb freigegeben: Die Prüfpunkte in Kapitel 7 des [Konzepts](docs/KONZEPT-TIME.md) sind offen.

## Ausprobieren

Braucht nur Git und Docker.

```bash
bash scripts/deploy-lokal.sh
```

Unter Windows genügt ein Doppelklick auf `scripts\deploy-lokal.cmd`. Das Skript holt den Stand, führt den Zweig mit `main`
zusammen, baut das Image und ersetzt den Container `eduksx-time`. Danach läuft die Anwendung mit erfundenen Personen unter
<http://localhost:8180>. Zugänge, Optionen und der Betrieb auf einem Server stehen in [docs/DEPLOY.md](docs/DEPLOY.md).

## Entwickeln

PHP 8.5, Composer, Node 26. Grundlage sind Laravel 13, Inertia mit React und TypeScript, `eduksx/core` und `@eduksx/ui`.

```bash
composer install && npm install
cp .env.example .env && php artisan key:generate
touch database/database.sqlite && php artisan migrate
TIME_DEMO=true php artisan time:demo
composer dev
```

Prüfen: `composer ci:check` und `npm test`.

## Dokumente

| Dokument | Inhalt |
| --- | --- |
| [Konzept](docs/KONZEPT-TIME.md) | Anforderungen, Entscheide, Prüfpunkte |
| [Projektstand](docs/PROJEKTSTAND.md) | was umgesetzt ist, Aufbau des Codes |
| [Betrieb](docs/DEPLOY.md) | lokal und auf dem Server, Sicherung |
| [Datenschutz](docs/DATENSCHUTZ.md) | Datenfluss, Fristen, Zugriff |
| [Rollen und Rechte](docs/ROLLEN-RECHTE.md) | aus dem Code erzeugt |
| [Lizenzen](docs/LIZENZEN.md) | verwendete Komponenten |
| [API](openapi/time-v1.json) | OpenAPI 3.1, in der Anwendung unter `/api/docs` |

Plattformweite Vorgaben stehen in [EduKSX-Architektur](https://github.com/MarkusKeller8200/EduKSX-Architektur). Den klickbaren
Prototyp gibt es in [EduKSX-Prototyp](https://github.com/MarkusKeller8200/EduKSX-Prototyp).
