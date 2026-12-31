# Rollen und Rechte – time

> Erzeugt mit `php artisan eduksx:rollen-rechte` aus `config/eduksx.php` (`access`) – nicht von Hand ändern.
> Regeln: EduKSX-Architektur KONZEPT-ROLLEN (RO1–RO3). Geprüft wird immer das Recht, nie der Rollenname.

| Recht | Bezeichnung | Scope | Schutzklasse | `reader` | `editor` | `admin` | `emergency` | `supervisor` | Super-Admin |
| --- | --- | --- | --- | :---: | :---: | :---: | :---: | :---: | :---: |
| `accounts.manage` | Konten anlegen, sperren und Rollen vergeben | `time:accounts.admin` | privileged |  |  | ✓ |  |  | ✓ |
| `accounts.passkey_exception` | Befristete Ausnahme von der Passkey-Pflicht erteilen | `time:accounts.admin` | privileged |  |  | ✓ |  |  | ✓ |
| `accounts.reset_factor` | Zweiten Faktor zurücksetzen, auch als zweite Person bestätigen | `time:accounts.admin` | privileged |  |  | ✓ |  |  | ✓ |
| `month_closings.read_totals` | Monatssummen aller Personen lesen und exportieren | `time:month_closings.read` | normal |  | ✓ | ✓ |  |  | ✓ |
| `own_time.read` | Eigene Zeiten, Abwesenheiten und Monate lesen | `time:own_time.read` | normal | ✓ | ✓ | ✓ |  |  | ✓ |
| `own_time.write` | Stempeln, eigene Anträge stellen und Monate einreichen | `time:own_time.write` | normal | ✓ | ✓ | ✓ |  |  | ✓ |
| `people.read_schedules` | Personen, Arbeitsmodelle, Ferienguthaben und Vorgesetzte lesen | `time:people.read` | normal |  | ✓ | ✓ |  |  | ✓ |
| `people.write_schedules` | Arbeitsmodelle, Ferienguthaben, Saldovorträge, Vorgesetzte und Jahrespläne pflegen | `time:people.write` | normal |  | ✓ | ✓ |  |  | ✓ |
| `system.read` | Betriebsstand lesen | `time:system.admin` | privileged |  |  | ✓ | ✓ |  | ✓ |
| `system.write` | Angaben der Betreiberin pflegen | `time:system.admin` | privileged |  |  | ✓ |  |  | ✓ |
| `team_time.decide` | Abwesenheiten, Korrekturen und Monate des eigenen Teams entscheiden | `time:team_time.write` | privileged |  |  |  |  | ✓ | ✓ |
| `team_time.read_team` | Zeiten und Abwesenheiten des eigenen Teams lesen | `time:team_time.read` | normal, besonders schützenswert |  |  |  |  | ✓ | – |
| `time_rules.read` | Regeln, Arten und Kalender lesen | `time:time_rules.read` | normal | ✓ | ✓ | ✓ |  |  | ✓ |
| `time_rules.write` | Regeln, Arten und Kalender pflegen | `time:time_rules.write` | normal |  | ✓ | ✓ |  |  | ✓ |

Schutzklassen: `normal`; `privileged` verlangt den zweiten Faktor; `system` nur Super-Admin.
Super-Admin: alle Rechte ausser besonders schützenswerten (–); dafür braucht auch er eine Rolle (RO3) oder den
protokollierten Notfallzugriff: je Organisation höchstens 60 Minuten, mit Step-up und Grund, Meldung an die Admins (#66).
