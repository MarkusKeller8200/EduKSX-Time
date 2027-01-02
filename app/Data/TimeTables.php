<?php

namespace App\Data;

use App\Enums\AbsenceStatus;
use App\Enums\AdjustmentKind;
use App\Enums\AnnualCategory;
use App\Enums\BookingKind;
use App\Enums\BookingOrigin;
use App\Enums\CalendarDayKind;
use App\Enums\CorrectionStatus;
use App\Enums\EmploymentGroup;
use App\Enums\HalfDay;
use App\Enums\MonthStatus;
use App\Enums\RecoveryKind;
use App\Enums\Role;
use App\Enums\ScheduleSource;
use EduKSX\Core\Data\DataClass;
use EduKSX\Core\Database\TableKind;

/**
 * Datenkatalog des Moduls (DB-Standard A3a, A8, B2): je Tabelle Art und Beschreibung, je Spalte Begriff, Datenklasse und
 * Werte. Daraus entstehen Historie, Auskunft und die Prüfungen im Konformitätstest.
 */
final class TimeTables
{
    private const I = DataClass::Internal;

    private const P = DataClass::Personal;

    private const S = DataClass::Sensitive;

    private const X = DataClass::Secret;

    /** Standardspalten, deren Klasse in allen Tabellen gleich ist. */
    private const STANDARD = ['id', 'organization_id', 'user_id', 'created_at', 'created_by_id', 'updated_at', 'updated_by_id', 'lock_version', 'decided_by_id', 'decided_at'];

    /**
     * @return array<string, array{kind: TableKind, table: array{0: string, 1: string, 2: string}, columns: array<string, array{0: DataClass, 1: string, 2?: string, 3?: class-string|array<string, string>}>}>
     */
    public static function all(): array
    {
        $person = ['user_id' => [self::I, 'Person', 'Verweis auf das Konto']];
        $decision = [
            'decided_by_id' => [self::I, 'Entschieden von', 'Verweis auf die vorgesetzte Person'],
            'decided_at' => [self::I, 'Entschieden am', 'Zeitpunkt des Entscheids'],
            'decision_note' => [self::P, 'Bemerkung zum Entscheid', 'Freitext der vorgesetzten Person'],
        ];
        $period = ['valid_from' => [self::I, 'Gültig ab', 'erster Tag'], 'valid_until' => [self::I, 'Gültig bis', 'letzter Tag; leer = offen']];

        return [
            'organizations' => ['kind' => TableKind::Main, 'table' => ['Schule', 'eine Zeile je Schule', 'Kopie bis zur Anbindung an EduKSX-Connect'], 'columns' => [
                'name' => [self::I, 'Name der Schule'],
                'platform_id' => [self::I, 'Plattform-ID', 'Kennung in EduKSX-Connect'],
            ]],
            'users' => ['kind' => TableKind::Organization, 'table' => ['Konto', 'lokale Konten der Schule', 'bis zur Anbindung an EduKSX-Ident'], 'columns' => [
                'platform_id' => [self::I, 'Plattform-ID', 'Kennung in EduKSX-Ident'],
                'name' => [self::P, 'Name'],
                'email' => [self::P, 'E-Mail', 'nur zur Anmeldung'],
                'password' => [self::X, 'Passwort', 'nur als Hash'],
                'role' => [self::I, 'Rolle', 'bestimmt die Rechte', Role::class],
                'two_factor_secret' => [self::X, 'Schlüssel des zweiten Faktors', 'verschlüsselt'],
                'two_factor_recovery_codes' => [self::X, 'Wiederherstellungscodes', 'nur als Hash'],
                'two_factor_confirmed_at' => [self::I, 'Zweiter Faktor eingerichtet am'],
                'two_factor_last_step' => [self::I, 'Letzter Zeitschritt', 'verhindert die Wiederverwendung eines Codes'],
                'passkey_notice_at' => [self::I, 'Passkeys zu prüfen seit', 'Hinweis an die Person bei der nächsten Anmeldung'],
                'last_login_on' => [self::P, 'Letzte Anmeldung', 'nur das Datum'],
                'disabled_at' => [self::I, 'Gesperrt am'],
                'emergency_number' => [self::I, 'Notfallkonto', '1 oder 2; leer bei Konten von Personen'],
                'factor_link_required_at' => [self::I, 'Zweiter Faktor zurückgesetzt am', 'bis zum neuen Faktor öffnet das Passwort allein nichts'],
                'lock_reason' => [self::I, 'Grund der Sperre', 'nur: ohne Passkey nach Ablauf der Frist'],
                'role_changed_at' => [self::I, 'Rechte geändert am', 'schützt das Konto noch 7 Tage wie eines mit erhöhten Rechten'],
                'access_changed_at' => [self::I, 'Sperre oder Rolle geändert am', 'beendet offene Links und begonnene Anmeldungen'],
                'email_changed_at' => [self::I, 'E-Mail durch die Administration geändert am', 'sperrt das Zurücksetzen 7 Tage'],
                'previous_email' => [self::P, 'Bisherige E-Mail', 'für Links, bis die neue bestätigt ist; danach gelöscht, auch im Änderungsprotokoll nie mit Inhalt'],
                'email_unconfirmed_since' => [self::I, 'Neue E-Mail unbestätigt seit', 'bestimmt, welcher zweite Faktor sie bestätigen darf; danach leer, im Änderungsprotokoll bis zu dessen Frist'],
                'email_changed_by_id' => [self::I, 'E-Mail geändert von', 'Verweis auf das Konto; bestätigen muss eine andere Person; danach leer, im Änderungsprotokoll bis zu dessen Frist'],
            ]],
            'account_recoveries' => ['kind' => TableKind::Personal, 'table' => ['Eingriff in den Zugang', 'Zurücksetzen durch die Administration', 'erschwert, dass eine Person allein ein Konto übernimmt; gelöscht nach Ablauf der Links'], 'columns' => $person + [
                'recovery_kind' => [self::I, 'Art', 'was zurückgesetzt wurde', RecoveryKind::class],
                'recovered_at' => [self::I, 'Zeitpunkt'],
            ]],
            'admin_requests' => ['kind' => TableKind::Personal, 'table' => ['Antrag auf Administration', 'wartet auf die zweite Person', 'damit niemand allein eine weitere Administration schafft; gelöscht mit dem Entscheid oder nach 7 Tagen'], 'columns' => $person + [
                'requested_by_id' => [self::I, 'Beantragt von', 'Verweis auf das Konto'],
                'access_version' => [self::X, 'Stand des Zugangs', 'Prüfwert; ein Eingriff in das Konto beendet den Antrag'],
                'expires_at' => [self::I, 'Gültig bis'],
            ]],
            'device_sessions' => ['kind' => TableKind::Personal, 'table' => ['Verbundenes Gerät', 'Gerätesitzung fürs Stempeln', 'öffnet nur Stempeln und den heutigen Tag'], 'columns' => $person + [
                'installation_id' => [self::I, 'Installation', 'zufällige Kennung aus dem Browser, keine Gerätekennung'],
                'label' => [self::P, 'Bezeichnung', 'selbst gewählt'],
                'token_hash' => [self::X, 'Schlüssel', 'nur als Hash'],
                'last_used_on' => [self::P, 'Zuletzt benutzt', 'nur das Datum'],
                'expires_at' => [self::I, 'Gültig bis'],
                'revoked_at' => [self::I, 'Widerrufen am'],
            ]],
            'push_subscriptions' => ['kind' => TableKind::Personal, 'table' => ['Push-Adresse', 'Mittagshinweise bei geschlossener App', 'freiwillig, endet mit der Gerätesitzung'], 'columns' => $person + [
                'device_session_id' => [self::I, 'Gerät', 'Verweis auf die Gerätesitzung'],
                'endpoint' => [self::X, 'Adresse beim Push-Dienst', 'verschlüsselt'],
                'endpoint_hash' => [self::X, 'Prüfwert der Adresse', 'verhindert, dass ein Browser zu zwei Konten gehört'],
                'public_key' => [self::X, 'Schlüssel des Geräts', 'verschlüsselt'],
                'auth_token' => [self::X, 'Geheimnis des Geräts', 'verschlüsselt'],
                'lunch_minute' => [self::P, 'Beginn der Mittagspause', 'Minuten seit Mitternacht, Ortszeit'],
                'lunch_length_minutes' => [self::P, 'Dauer der Mittagspause', 'Minuten'],
                'has_sound' => [self::I, 'Mit Ton'],
                'start_sent_on' => [self::P, 'Hinweis zum Beginn gesendet am', 'nur das Datum, verhindert doppelte Hinweise'],
                'end_sent_booking_id' => [self::I, 'Hinweis zum Ende gesendet für', 'Verweis auf die Buchung der Pause'],
            ]],
            'workplaces' => ['kind' => TableKind::Organization, 'table' => ['Arbeitsort', 'Orte der Schule mit Umkreis', 'nie ein Standort von Personen'], 'columns' => [
                'name' => [self::I, 'Name'],
                'latitude_e6' => [self::I, 'Breite', 'Millionstelgrad, WGS 84'],
                'longitude_e6' => [self::I, 'Länge', 'Millionstelgrad, WGS 84'],
                'radius_meters' => [self::I, 'Umkreis', 'Meter'],
                'is_active' => [self::I, 'Aktiv'],
            ]],
            'supervisor_assignments' => ['kind' => TableKind::Personal, 'table' => ['Vorgesetzte Person', 'Zuordnung mit Gültigkeit', 'bestimmt, wer visiert und das Team sieht'], 'columns' => $person + $period + [
                'supervisor_id' => [self::P, 'Vorgesetzte Person', 'Verweis auf das Konto'],
            ]],
            'working_time_rules' => ['kind' => TableKind::Organization, 'table' => ['Arbeitszeitregel', 'Regeln der Schule mit Gültigkeit', 'Grundlage jeder Berechnung'], 'columns' => ['valid_from' => $period['valid_from']] + [
                'daily_target_minutes' => [self::I, 'Tagessoll', 'Minuten bei 100 %'],
                'break_steps' => [self::I, 'Pausenregel', 'Stufen: ab Arbeitszeit, Mindestpause (Minuten)'],
                'undo_seconds' => [self::I, 'Frist zum Rückgängigmachen', 'Sekunden'],
                'max_backdate_days' => [self::I, 'Frist zum Nachtragen', 'Tage'],
            ]],
            'booking_types' => ['kind' => TableKind::Organization, 'table' => ['Buchungsart', 'Auswahl beim Stempeln', 'z. B. Arbeitszeit, Homeoffice'], 'columns' => [
                'type_key' => [self::I, 'Schlüssel'],
                'name' => [self::I, 'Name'],
                'symbol' => [self::I, 'Symbol', 'Anzeige in der App', ['work' => 'Arbeit', 'home' => 'Homeoffice', 'external' => 'Auswärts', 'training' => 'Weiterbildung']],
                'sort_order' => [self::I, 'Reihenfolge'],
                'is_active' => [self::I, 'Aktiv'],
            ]],
            'work_schedules' => ['kind' => TableKind::Personal, 'table' => ['Arbeitsmodell', 'Pensum und Arbeitstage mit Gültigkeit', 'Grundlage der Sollzeit'], 'columns' => $person + $period + [
                'employment_group' => [self::P, 'Personalgruppe', 'Personal oder Lehrperson', EmploymentGroup::class],
                'workload_basis_points' => [self::P, 'Pensum', 'Hundertstelprozent'],
                'job_title' => [self::P, 'Funktion'],
                'workdays' => [self::P, 'Arbeitstage', '1 = Montag bis 7 = Sonntag'],
                'daily_target_minutes' => [self::P, 'Eigenes Tagessoll', 'Minuten; leer = aus Regel und Pensum'],
                'is_off_in_school_holidays' => [self::P, 'Frei in den Schulferien'],
                'source' => [self::I, 'Herkunft', 'von Hand oder aus dem Stellenplan', ScheduleSource::class],
                'staffing_release_id' => [self::I, 'Freigabe im Stellenplan', 'Verweis auf EduKSX-Staffing'],
            ]],
            'calendar_days' => ['kind' => TableKind::Organization, 'table' => ['Kalendertag', 'Feiertage, freie Tage und Schulferien', 'senkt die Sollzeit'], 'columns' => [
                'starts_on' => [self::I, 'Erster Tag'],
                'ends_on' => [self::I, 'Letzter Tag'],
                'name' => [self::I, 'Name'],
                'kind' => [self::I, 'Art', 'Wirkung auf die Sollzeit', CalendarDayKind::class],
                'target_percent' => [self::I, 'Soll-Anteil', 'Prozent des Tagessolls'],
            ]],
            'bookings' => ['kind' => TableKind::Personal, 'table' => ['Buchung', 'Kommen, Pause und Gehen', 'nie überschrieben, nur storniert oder ersetzt'], 'columns' => $person + [
                'booking_type_id' => [self::P, 'Buchungsart'],
                'device_session_id' => [self::I, 'Gerät', 'Verweis auf die Gerätesitzung'],
                'replaces_id' => [self::I, 'Ersetzt', 'Verweis auf die korrigierte Buchung'],
                'booking_correction_id' => [self::I, 'Korrektur', 'Verweis auf den Antrag'],
                'booking_kind' => [self::P, 'Art', 'Schritt der Stempeluhr', BookingKind::class],
                'booked_at' => [self::P, 'Zeitpunkt', 'UTC, auf die Sekunde'],
                'work_on' => [self::P, 'Arbeitstag', 'Tag des Kommens'],
                'origin' => [self::I, 'Herkunft', 'App, Browser, Nachtrag oder Korrektur', BookingOrigin::class],
                'is_offline' => [self::I, 'Offline erfasst'],
                'clock_offset_seconds' => [self::I, 'Abweichung der Uhr', 'Serverzeit minus Gerätezeit'],
                'is_clock_deviant' => [self::I, 'Uhr weicht ab', 'Hinweis für die Prüfung'],
                'received_at' => [self::I, 'Eingegangen am'],
                'cancelled_at' => [self::I, 'Storniert am'],
                'cancel_reason' => [self::I, 'Grund des Stornos', 'fester Wert', ['undone' => 'Rückgängig gemacht', 'undone_offline' => 'Später übertragen rückgängig gemacht', 'corrected' => 'Durch Korrektur ersetzt']],
            ]],
            'booking_corrections' => ['kind' => TableKind::Personal, 'table' => ['Korrekturantrag', 'neue Buchungen für einen Tag', 'wirkt erst nach der Bestätigung'], 'columns' => $person + $decision + [
                'work_on' => [self::P, 'Arbeitstag'],
                'proposed_bookings' => [self::P, 'Vorgeschlagene Buchungen'],
                'reason' => [self::P, 'Begründung'],
                'status' => [self::I, 'Stand', 'Verlauf des Antrags', CorrectionStatus::class],
            ]],
            'absence_types' => ['kind' => TableKind::Organization, 'table' => ['Abwesenheitsart', 'Kategorien ohne Diagnose', 'bestimmt Wirkung auf Soll und Ferien'], 'columns' => [
                'type_key' => [self::I, 'Schlüssel'],
                'name' => [self::I, 'Name'],
                'counts_as_target' => [self::I, 'Zählt als Sollzeit'],
                'reduces_vacation' => [self::I, 'Bezieht Ferien'],
                'needs_approval' => [self::I, 'Braucht eine Bewilligung'],
                'is_sensitive' => [self::I, 'Besonders schützenswert'],
                'sort_order' => [self::I, 'Reihenfolge'],
                'is_active' => [self::I, 'Aktiv'],
            ]],
            'absences' => ['kind' => TableKind::Personal, 'table' => ['Abwesenheit', 'Kategorie und Zeitraum', 'nie eine Diagnose'], 'columns' => $person + $decision + $period + [
                'absence_type_id' => [self::S, 'Abwesenheitsart', 'kann die Gesundheit betreffen'],
                'half_day' => [self::P, 'Halber Tag', 'Vormittag oder Nachmittag', HalfDay::class],
                'status' => [self::I, 'Stand', 'Verlauf des Antrags', AbsenceStatus::class],
                'remark' => [self::S, 'Bemerkung', 'freiwillig; Hinweis: keine Angaben zur Gesundheit'],
            ]],
            'vacation_entitlements' => ['kind' => TableKind::Personal, 'table' => ['Ferienguthaben', 'Anspruch und Übertrag je Jahr', 'in Zehnteltagen'], 'columns' => $person + [
                'entitlement_year' => [self::I, 'Jahr'],
                'entitlement_tenths' => [self::P, 'Anspruch', 'Zehnteltage'],
                'carried_over_tenths' => [self::P, 'Übertrag', 'Zehnteltage'],
            ]],
            'balance_adjustments' => ['kind' => TableKind::Personal, 'table' => ['Saldobuchung', 'Vortrag zum Stichtag oder Ausgleich', 'ändert den Saldo ohne Buchung'], 'columns' => $person + [
                'effective_on' => [self::I, 'Wirksam am'],
                'adjustment_kind' => [self::I, 'Art', 'Vortrag oder Ausgleich', AdjustmentKind::class],
                'minutes' => [self::P, 'Minuten'],
                'reason' => [self::P, 'Begründung'],
            ]],
            'month_closings' => ['kind' => TableKind::Personal, 'table' => ['Monatsabschluss', 'festgehaltene Summen und Visum', 'sperrt den Monat ab dem Einreichen'], 'columns' => $person + $decision + [
                'month_on' => [self::I, 'Monat', 'erster Tag'],
                'status' => [self::I, 'Stand', 'Verlauf des Visums', MonthStatus::class],
                'target_minutes' => [self::P, 'Soll'],
                'actual_minutes' => [self::P, 'Ist'],
                'absence_minutes' => [self::P, 'Abwesenheit', 'angerechnete Minuten'],
                'adjustment_minutes' => [self::P, 'Saldobuchungen'],
                'carried_minutes' => [self::P, 'Übertrag', 'Saldo am Ende des Vormonats'],
                'total_minutes' => [self::P, 'Saldo', 'am Ende des Monats'],
                'vacation_taken_tenths' => [self::P, 'Ferien bezogen', 'Zehnteltage im Jahr'],
                'vacation_remaining_tenths' => [self::P, 'Ferien Rest', 'Zehnteltage'],
                'submitted_at' => [self::I, 'Eingereicht am'],
            ]],
            'annual_plans' => ['kind' => TableKind::Personal, 'table' => ['Jahresplan', 'Sollstunden einer Lehrperson je Schuljahr', 'nach Tätigkeitsbereich'], 'columns' => $person + [
                'starts_on' => [self::I, 'Beginn'],
                'ends_on' => [self::I, 'Ende'],
                'teaching_minutes' => [self::P, 'Unterricht'],
                'school_minutes' => [self::P, 'Schule'],
                'collaboration_minutes' => [self::P, 'Zusammenarbeit'],
                'training_minutes' => [self::P, 'Weiterbildung'],
                'carried_minutes' => [self::P, 'Übertrag', 'aus dem Vorjahr'],
            ]],
            'annual_work_entries' => ['kind' => TableKind::Personal, 'table' => ['Jahresarbeitszeit', 'erfasste Zeit je Bereich', 'von der Lehrperson geführt'], 'columns' => $person + [
                'worked_on' => [self::P, 'Tag'],
                'category' => [self::P, 'Bereich', 'nach Berufsauftrag', AnnualCategory::class],
                'minutes' => [self::P, 'Minuten'],
                'remark' => [self::P, 'Bemerkung', 'kurz, ohne Namen'],
            ]],
            'outbox_events' => ['kind' => TableKind::Helper, 'table' => ['Ausgehendes Ereignis', 'Warteschlange für EduKSX-Connect', 'nur Kennungen, keine Personendaten'], 'columns' => [
                'type' => [self::I, 'Ereignisart'],
                'payload' => [self::I, 'Inhalt', 'nur Kennungen'],
                'occurred_at' => [self::I, 'Eingetreten am'],
                'delivered_at' => [self::I, 'Zugestellt am'],
                'event_id' => [self::I, 'Ereignis-ID', 'eindeutig'],
            ]],
        ];
    }

    /** @return array<string, TableKind> */
    public static function kinds(): array
    {
        return array_map(fn (array $table): TableKind => $table['kind'], self::all());
    }

    /** @return array<string, array<string, DataClass>> */
    public static function classes(): array
    {
        return array_map(fn (array $table): array => array_fill_keys(self::STANDARD, self::I) + array_map(fn (array $column): DataClass => $column[0], $table['columns']), self::all());
    }

    /** @return array<string, array{table: array{0: string, 1: string, 2: string}, columns: array<string, list<mixed>>}> */
    public static function descriptions(): array
    {
        return array_map(fn (array $table): array => [
            'table' => $table['table'],
            'columns' => array_map(fn (array $column): array => [$column[1], $column[2] ?? '', $column[3] ?? null], $table['columns']),
        ], self::all());
    }

    /**
     * Zwecke der Bearbeitung (KONZEPT-DATENSCHUTZ-ZH; docs/DATENSCHUTZ.md §2).
     *
     * @return array<string, array<string, mixed>>
     */
    public static function purposes(): array
    {
        $basis = 'Personalrecht der Trägerschaft, Arbeitsgesetz (Pflicht zur Zeiterfassung); ZU PRÜFEN durch die Schule';
        $retention = config('time.retention.working_time_months').' Monate nach Ende des Jahres (ZU PRÜFEN)';

        return [
            'time_recording' => ['purpose' => 'Arbeitszeit erfassen und Saldo berechnen', 'basis' => $basis, 'scope' => 'Mitarbeitende der Schule', 'subjects' => 'Mitarbeitende', 'recipients' => 'eigene Person, vorgesetzte Person; Schulverwaltung nur Monatssummen', 'retention' => $retention, 'tables' => ['bookings', 'booking_corrections', 'booking_types', 'working_time_rules', 'work_schedules', 'calendar_days', 'balance_adjustments', 'month_closings', 'workplaces'], 'operations' => ['erfassen', 'berechnen', 'visieren', 'exportieren', 'löschen']],
            'absences' => ['purpose' => 'Abwesenheiten bewilligen und Ferienguthaben führen', 'basis' => $basis, 'scope' => 'Mitarbeitende der Schule', 'subjects' => 'Mitarbeitende', 'recipients' => 'eigene Person, vorgesetzte Person; Schulverwaltung nur Summen', 'retention' => $retention, 'tables' => ['absences', 'absence_types', 'vacation_entitlements'], 'operations' => ['beantragen', 'bewilligen', 'berechnen', 'löschen']],
            'annual_work' => ['purpose' => 'Jahresarbeitszeit der Lehrpersonen führen', 'basis' => 'Berufsauftrag des Kantons Zürich; ZU PRÜFEN durch die Schule', 'scope' => 'Lehrpersonen mit Jahresplan', 'subjects' => 'Lehrpersonen', 'recipients' => 'eigene Person', 'retention' => $retention, 'tables' => ['annual_plans', 'annual_work_entries'], 'operations' => ['planen', 'erfassen', 'berechnen', 'löschen']],
            'access' => ['purpose' => 'Anmelden, Rechte und verbundene Geräte', 'basis' => 'Informationssicherheit nach IDG', 'scope' => 'alle Konten', 'subjects' => 'Mitarbeitende', 'recipients' => 'Administration', 'retention' => 'bis zur Löschung des Kontos; Geräte 30 Tage nach Ablauf', 'tables' => ['organizations', 'users', 'account_recoveries', 'admin_requests', 'device_sessions', 'supervisor_assignments'], 'operations' => ['anmelden', 'berechtigen', 'widerrufen']],
            'lunch_hints' => ['purpose' => 'An Beginn und Ende der Mittagspause erinnern, auch bei geschlossener App', 'basis' => 'freiwillig, von der Person selbst eingeschaltet; ZU PRÜFEN durch die Schule', 'scope' => 'Mitarbeitende, die den Hinweis einschalten', 'subjects' => 'Mitarbeitende', 'recipients' => 'Push-Dienst des Browsers (Apple, Google oder Mozilla): Adresse des Geräts und Zeitpunkt, Inhalt verschlüsselt', 'retention' => 'bis zum Ausschalten, zum Trennen des Geräts oder zu dessen Ablauf', 'tables' => ['push_subscriptions'], 'operations' => ['einschalten', 'erinnern', 'löschen']],
            'events' => ['purpose' => 'Ereignisse an EduKSX-Connect melden', 'basis' => 'Plattformvertrag; ohne Personendaten', 'scope' => 'Stand der Monatsabschlüsse, nur Kennungen', 'subjects' => 'keine direkt bestimmbaren', 'recipients' => 'EduKSX-Connect', 'retention' => config('time.retention.outbox_days').' Tage', 'tables' => ['outbox_events'], 'operations' => ['melden', 'löschen']],
        ];
    }
}
