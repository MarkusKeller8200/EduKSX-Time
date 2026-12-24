<?php

namespace App\Console\Commands;

use App\Models\Absence;
use App\Models\AnnualPlan;
use App\Models\AnnualWorkEntry;
use App\Models\BalanceAdjustment;
use App\Models\Booking;
use App\Models\BookingCorrection;
use App\Models\DeviceSession;
use App\Models\MonthClosing;
use App\Models\User;
use App\Models\VacationEntitlement;
use App\Time\LocalTime;
use App\Time\RetentionCarry;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Fristen durchsetzen (TIM-P-04): Zeitdaten ganzer Jahre nach Ablauf der Frist, abgelaufene Geräte und zugestellte
 * Ereignisse. Vor dem Löschen hält eine Saldobuchung den Stand fest, damit laufende Salden gleich bleiben.
 */
class PruneExpired extends Command
{
    protected $signature = 'time:loeschfristen {--ausfuehren : wirklich löschen; ohne Angabe nur zählen}';

    protected $description = 'Zeitdaten, Geräte und Ereignisse nach Ablauf der Fristen löschen';

    public function handle(): int
    {
        $isRun = (bool) $this->option('ausfuehren');
        $months = max(12, (int) config('time.retention.working_time_months'));
        // Frist läuft ab Ende des Jahres: gelöscht werden nur ganze Kalenderjahre
        $cutoff = substr(now()->subMonths($months)->format('Y-m-d'), 0, 4).'-01-01';
        $queries = [
            'Buchungen' => Booking::query()->where('work_on', '<', $cutoff),
            'Korrekturanträge' => BookingCorrection::query()->where('work_on', '<', $cutoff),
            'Abwesenheiten' => Absence::query()->where('valid_until', '<', $cutoff),
            'Ferienguthaben' => VacationEntitlement::query()->where('entitlement_year', '<', (int) $cutoff),
            'Saldobuchungen' => BalanceAdjustment::query()->where('effective_on', '<', $cutoff),
            'Monatsabschlüsse' => MonthClosing::query()->where('month_on', '<', $cutoff),
            'Jahresarbeitszeit' => AnnualWorkEntry::query()->where('worked_on', '<', $cutoff),
            'Jahrespläne' => AnnualPlan::query()->where('ends_on', '<', $cutoff),
            'Geräte' => DeviceSession::query()->where(fn ($query) => $query->where('expires_at', '<', now()->subDays((int) config('time.retention.device_session_days')))->orWhere('revoked_at', '<', now()->subDays((int) config('time.retention.device_session_days')))),
        ];
        DB::transaction(function () use ($queries, $isRun, $cutoff): void {
            if ($isRun) {
                foreach (User::query()->inOrganization()->get() as $user) {
                    RetentionCarry::hold($user, $cutoff);
                }
            }
            foreach ($queries as $label => $query) {
                $this->components->twoColumnDetail($label, (string) ($isRun ? $query->delete() : $query->count()));
            }
            $events = DB::table('outbox_events')->where('occurred_at', '<', now()->subDays((int) config('time.retention.outbox_days')));
            $changes = DB::table('data_changes')->where('occurred_at', '<', LocalTime::startOf($cutoff));
            $this->components->twoColumnDetail('Änderungsverlauf', (string) ($isRun ? $changes->delete() : $changes->count()));
            $this->components->twoColumnDetail('Ereignisse', (string) ($isRun ? $events->delete() : $events->count()));
        });
        $this->components->info(($isRun ? 'Gelöscht' : 'Zu löschen').': Zeitdaten vor dem '.LocalTime::format($cutoff).'.');

        return self::SUCCESS;
    }
}
