<?php

namespace App\Http\Controllers\Pages;

use App\Auth\AdminRequests;
use App\Auth\FactorResets;
use App\Auth\PasskeyDuty;
use App\Console\Commands\PruneExpired;
use App\Http\Controllers\Controller;
use App\Http\Present;
use App\Models\AbsenceType;
use App\Models\AnnualPlan;
use App\Models\BalanceAdjustment;
use App\Models\BookingType;
use App\Models\CalendarDay;
use App\Models\MonthClosing;
use App\Models\Organization;
use App\Models\SupervisorAssignment;
use App\Models\User;
use App\Models\VacationEntitlement;
use App\Models\WorkingTimeRule;
use App\Models\Workplace;
use App\Models\WorkSchedule;
use App\Support\AppVersion;
use App\Support\InstanceSettings;
use App\Time\LocalTime;
use Carbon\CarbonImmutable;
use EduKSX\Core\Accounts\PasskeyExceptions;
use EduKSX\Core\Accounts\PasskeyRequirement;
use EduKSX\Core\Data\Actor;
use EduKSX\Core\Federation\EmergencyAccess;
use EduKSX\Core\Module;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Seiten der Schulverwaltung und der Administration. Sie zeigen keine einzelnen Buchungen oder Abwesenheiten. */
class AdminPages extends Controller
{
    public function people(): Response
    {
        $today = LocalTime::today();
        $users = User::query()->inOrganization()->with(['workSchedules', 'supervisorAssignments.supervisor'])->orderBy('name')->get();

        return Inertia::render('verwaltung/personen', [
            'people' => $users->map(function (User $user) use ($today): array {
                $schedule = $user->workSchedules->first(fn (WorkSchedule $schedule): bool => $schedule->valid_from <= $today && ($schedule->valid_until === null || $schedule->valid_until >= $today));
                $supervisor = $user->supervisorAssignments->first(fn (SupervisorAssignment $assignment): bool => $assignment->valid_from <= $today && ($assignment->valid_until === null || $assignment->valid_until >= $today));

                return [
                    'id' => $user->id,
                    'name' => $user->name,
                    'is_active' => $user->isActive(),
                    'schedule' => $schedule !== null ? Present::schedule($schedule) : null,
                    'supervisor_name' => $supervisor?->supervisor->name,
                ];
            })->all(),
        ]);
    }

    public function person(string $user): Response
    {
        $person = User::query()->inOrganization()->findOrFail($user);
        $year = (int) substr(LocalTime::today(), 0, 4);

        return Inertia::render('verwaltung/person', [
            'person' => ['id' => $person->id, 'name' => $person->name, 'is_active' => $person->isActive()],
            'schedules' => $person->workSchedules->map(Present::schedule(...))->all(),
            'supervisors' => SupervisorAssignment::query()->with('supervisor')->where('user_id', $person->id)->orderByDesc('valid_from')->get()->map(Present::supervisorAssignment(...))->all(),
            'entitlements' => VacationEntitlement::query()->where('user_id', $person->id)->orderByDesc('entitlement_year')->get()->map(Present::entitlement(...))->all(),
            'adjustments' => BalanceAdjustment::query()->where('user_id', $person->id)->orderByDesc('effective_on')->get()->map(Present::adjustment(...))->all(),
            'annualPlans' => AnnualPlan::query()->where('user_id', $person->id)->orderByDesc('starts_on')->get()->map(Present::annualPlan(...))->all(),
            'candidates' => User::query()->inOrganization()->whereNull('disabled_at')->whereNotIn('id', [$person->id, $this->me()->id])->orderBy('name')->get(['id', 'name'])->map(fn (User $user): array => ['id' => $user->id, 'name' => $user->name])->all(),
            'today' => LocalTime::today(),
            'year' => $year,
            'defaultVacationDays' => (int) config('time.defaults.vacation_days'),
        ]);
    }

    public function rules(): Response
    {
        return Inertia::render('verwaltung/regeln', ['rules' => WorkingTimeRule::query()->orderByDesc('valid_from')->get()->map(Present::rule(...))->all(), 'today' => LocalTime::today()]);
    }

    public function workplaces(): Response
    {
        return Inertia::render('verwaltung/arbeitsorte', ['workplaces' => Workplace::query()->orderBy('name')->get()->map(Present::workplace(...))->all()]);
    }

    public function types(): Response
    {
        return Inertia::render('verwaltung/arten', [
            'bookingTypes' => BookingType::query()->orderBy('sort_order')->get()->map(Present::bookingType(...))->all(),
            'absenceTypes' => AbsenceType::query()->orderBy('sort_order')->get()->map(Present::absenceType(...))->all(),
        ]);
    }

    public function calendar(Request $request): Response
    {
        $year = (int) $request->query('jahr', substr(LocalTime::today(), 0, 4));
        $year = $year >= 2020 && $year <= 2100 ? $year : (int) substr(LocalTime::today(), 0, 4);

        return Inertia::render('verwaltung/kalender', [
            'year' => $year,
            'days' => CalendarDay::query()->where('starts_on', '<=', "{$year}-12-31")->where('ends_on', '>=', "{$year}-01-01")->orderBy('starts_on')->get()->map(Present::calendarDay(...))->all(),
        ]);
    }

    public function months(Request $request): Response
    {
        $month = (string) $request->query('monat', '');
        $month = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month) === 1 ? $month : substr(LocalTime::addDays(LocalTime::monthStart(LocalTime::today()), -1), 0, 7);

        return Inertia::render('verwaltung/monate', ['month' => $month, 'currentMonth' => substr(LocalTime::today(), 0, 7), 'rows' => $this->monthRows($month)]);
    }

    /** Monatssummen als CSV (TIM-F-15); jeder Export steht im Sicherheitsprotokoll. */
    public function exportMonth(string $month): StreamedResponse
    {
        $rows = $this->monthRows($month);
        SecurityLog::record('export.month_closings', $this->me()->organization_id, ['month' => $month, 'rows' => count($rows)], null, new Actor('user', $this->me()->id));

        return response()->streamDownload(function () use ($rows): void {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                return;
            }
            fwrite($out, "\u{FEFF}");   // damit Excel die Umlaute erkennt
            fputcsv($out, ['Name', 'Status', 'Soll (h)', 'Ist mit Abwesenheiten (h)', 'Übertrag (h)', 'Saldo (h)', 'Ferien bezogen (Tage)', 'Ferien Rest (Tage)'], ';', '"', '');
            foreach ($rows as $row) {
                $closing = $row['closing'];
                $hours = fn (string $field): string => $closing !== null ? number_format($closing[$field] / 60, 2, '.', '') : '';
                fputcsv($out, [self::csvText($row['name']), $row['status_label'], $hours('target_minutes'), $hours('credited_minutes'), $hours('carried_minutes'), $hours('total_minutes'), $closing['vacation_taken_days'] ?? '', $closing['vacation_remaining_days'] ?? ''], ';', '"', '');
            }
            fclose($out);
        }, "eduksx-time-{$month}.csv", ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'no-store, private']);
    }

    public function users(Request $request, FactorResets $resets, PasskeyExceptions $exceptions): Response
    {
        $isDuty = PasskeyDuty::isOn();

        return Inertia::render('admin/benutzer', [
            'users' => User::query()->withPasskeyState()->inOrganization()->orderBy('name')->get()->map(Present::user(...))->all(),
            'linkHours' => (int) config('time.accounts.setup_link_hours'),
            'isResetByMail' => FactorResets::byMail(),
            'isPasskeyDuty' => $isDuty,
            'passkeyExceptions' => $isDuty ? array_map(fn (array $row): array => ['user_id' => $row['account_id'], 'until' => LocalTime::dateOf($row['until'])], $exceptions->running($request)) : [],
            'adminRequests' => AdminRequests::pending($this->me()),
            // diese neuen E-Mails bestätigt jemand anderes
            'ownEmailChanges' => User::query()->inOrganization()->whereNotNull('previous_email')->where('email_changed_by_id', $this->me()->id)->pluck('id')->all(),
            'pendingResets' => $resets->pending($request, $this->me()),
        ]);
    }

    public function system(PasskeyRequirement $requirement): Response
    {
        /** @var string|null $lastRun */
        $lastRun = Cache::get(PruneExpired::LAST_RUN);

        return Inertia::render('admin/system', [
            'version' => AppVersion::current(),
            'core' => Module::coreVersion(),
            'php' => PHP_VERSION,
            'database' => DB::connection()->getDriverName(),
            'timezone' => (string) config('time.timezone'),
            'retentionMonths' => (int) config('time.retention.working_time_months'),
            'lastRetentionRun' => $lastRun,
            // lief er noch nie, zählt die Zeit seit der Einrichtung
            'isRetentionOverdue' => CarbonImmutable::parse($lastRun ?? (string) Organization::query()->min('created_at'))->lt(now()->subDays(2)),
            'openEvents' => DB::table('outbox_events')->whereNull('delivered_at')->count(),
            'emergencyAccounts' => $this->emergencyAccounts(),
            'passkeyDuty' => $this->passkeyDuty($requirement),
            'settings' => InstanceSettings::forForm(),
        ]);
    }

    /**
     * Stand der Passkey-Pflicht und was für das Einschalten noch fehlt. Wer sie noch nicht erfüllt, steht hier absichtlich nicht.
     *
     * @return array{on_since: string|null, problems: list<string>, is_automatic: bool}
     */
    private function passkeyDuty(PasskeyRequirement $requirement): array
    {
        $since = PasskeyRequirement::enabledAt();

        return [
            'on_since' => $since !== null ? LocalTime::dateOf($since) : null,
            'problems' => [
                ...(FactorResets::byMail() ? [] : ['Mailserver und Funktionsadresse (EDUKSX_ACCOUNT_CONTACT) sind nicht eingerichtet. Ohne sie kommen Links zum Einrichten nicht an.']),
                ...array_values($requirement->problems()),
            ],
            'is_automatic' => (bool) config('eduksx.auth.passkey_required'),
        ];
    }

    /**
     * Stand der Notfallkonten und Fehler beim Versand (NK5), samt fehlendem Mailserver.
     *
     * @return list<array{status: 'ok'|'warning'|'error', text: string}>
     */
    private function emergencyAccounts(): array
    {
        $rows = array_map(fn (array $row): array => ['status' => $row[0], 'text' => $row[1]], EmergencyAccess::health());
        if (in_array(config('mail.default'), ['log', 'array', null], true)) {
            $rows[] = ['status' => 'warning', 'text' => 'Kein Mailserver eingerichtet: Meldungen zu Notfallkonten kommen nicht an.'];
        }

        if (! FactorResets::byMail()) {
            $rows[] = ['status' => 'warning', 'text' => 'Zurücksetzen des zweiten Faktors ohne Mail und zweite Person: Dafür braucht es den Mailserver und eine Funktionsadresse (EDUKSX_ACCOUNT_CONTACT). Bis dahin geht es bei Konten mit erhöhten Rechten nur auf dem Server.'];
        }

        if (DB::table('jobs')->where('created_at', '<', now()->subMinutes(10)->getTimestamp())->exists()) {
            $rows[] = ['status' => 'warning', 'text' => 'Meldungen warten seit mehr als zehn Minuten auf den Versand. Bitte den Planer prüfen.'];
        }

        return $rows;
    }

    /** @return list<array{id: string, name: string, status: string, status_label: string, closing: array<string, mixed>|null}> */
    private function monthRows(string $month): array
    {
        $closings = MonthClosing::query()->where('month_on', $month.'-01')->get()->keyBy('user_id');
        $users = User::query()->inOrganization()->where(fn ($query) => $query->whereNull('disabled_at')->orWhereIn('id', $closings->keys()))->orderBy('name')->get();

        return array_values($users->map(function (User $user) use ($closings): array {
            $closing = $closings->get($user->id);

            return ['id' => $user->id, 'name' => $user->name, 'status' => $closing->status->value ?? 'open', 'status_label' => $closing !== null ? $closing->status->label() : 'Offen', 'closing' => $closing !== null ? Present::closingTotals($closing) : null];
        })->all());
    }

    /** Text, den eine Tabellenkalkulation als Formel läse, mit Hochkomma entschärfen. */
    private static function csvText(string $value): string
    {
        return preg_match('/^[=+\-@\t\r]/', $value) === 1 ? "'".$value : $value;
    }
}
