<?php

/*
| Rechte und Rollen (KONZEPT-ROLLEN RO1–RO3). Geprüft wird immer das Recht (Gate), nie die Rolle.
| - reader = Mitarbeitende: nur die eigenen Zeiten
| - editor = Schulverwaltung: Regeln, Arbeitsmodelle, Ferien und Monatssummen, aber keine einzelnen Buchungen (TIM-P-03)
| - admin  = Konten und Betrieb
| - emergency = Notfallkonto 1 und 2, nur technische Rechte
| - supervisor = vorgesetzte Person, folgt aus der Zuordnung (TI7) und gilt nur für das eigene Team
| Matrix: docs/ROLLEN-RECHTE.md (php artisan eduksx:rollen-rechte).
*/
return [
    'abilities' => [
        'own_time.read' => ['scope_action' => 'read', 'label' => 'Eigene Zeiten, Abwesenheiten und Monate lesen'],
        'own_time.write' => ['scope_action' => 'write', 'label' => 'Stempeln, eigene Anträge stellen und Monate einreichen'],
        'time_rules.read' => ['scope_action' => 'read', 'label' => 'Regeln, Arten und Kalender lesen'],
        'time_rules.write' => ['scope_action' => 'write', 'label' => 'Regeln, Arten und Kalender pflegen'],
        'people.read_schedules' => ['scope_action' => 'read', 'label' => 'Personen, Arbeitsmodelle, Ferienguthaben und Vorgesetzte lesen'],
        'people.write_schedules' => ['scope_action' => 'write', 'label' => 'Arbeitsmodelle, Ferienguthaben, Saldovorträge, Vorgesetzte und Jahrespläne pflegen'],
        'month_closings.read_totals' => ['scope_action' => 'read', 'label' => 'Monatssummen aller Personen lesen und exportieren'],
        'team_time.read_team' => ['scope_action' => 'read', 'label' => 'Zeiten und Abwesenheiten des eigenen Teams lesen', 'sensitive' => true],
        'team_time.decide' => ['scope_action' => 'write', 'label' => 'Abwesenheiten, Korrekturen und Monate des eigenen Teams entscheiden', 'class' => 'privileged'],
        'accounts.manage' => ['scope_action' => 'admin', 'label' => 'Konten anlegen, sperren und Rollen vergeben'],
        'accounts.reset_factor' => ['scope_action' => 'admin', 'label' => 'Zweiten Faktor zurücksetzen, auch als zweite Person bestätigen'],
        'accounts.passkey_exception' => ['scope_action' => 'admin', 'label' => 'Befristete Ausnahme von der Passkey-Pflicht erteilen'],
        'system.read' => ['scope_action' => 'admin', 'label' => 'Betriebsstand lesen'],
        'system.write' => ['scope_action' => 'admin', 'label' => 'Angaben der Betreiberin pflegen'],
    ],
    'roles' => [
        'reader' => ['own_time.read', 'own_time.write', 'time_rules.read'],
        'editor' => ['reader', 'time_rules.write', 'people.read_schedules', 'people.write_schedules', 'month_closings.read_totals'],
        'admin' => ['editor', 'accounts.manage', 'accounts.reset_factor', 'accounts.passkey_exception', 'system.read', 'system.write'],
        // Notfallkonten (KONZEPT-ROLLEN MX10): Betriebsstand, keine Zeiten, keine Konten, keine Vergabe
        'emergency' => ['system.read'],
        'supervisor' => ['team_time.read_team', 'team_time.decide'],
    ],
];
