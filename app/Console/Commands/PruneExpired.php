<?php

namespace App\Console\Commands;

use App\Auth\Recovery;
use App\Models\Absence;
use App\Models\AccountRecovery;
use App\Models\AdminRequest;
use App\Models\AnnualPlan;
use App\Models\AnnualWorkEntry;
use App\Models\BalanceAdjustment;
use App\Models\Booking;
use App\Models\BookingCorrection;
use App\Models\DeviceSession;
use App\Models\MonthClosing;
use App\Models\PushSubscription;
use App\Models\SupervisorAssignment;
use App\Models\User;
use App\Models\VacationEntitlement;
use App\Models\WorkSchedule;
use App\Time\LocalTime;
use App\Time\RetentionCarry;
use EduKSX\Core\Accounts\AccountManagement;
use EduKSX\Core\Accounts\PasskeyRequirement;
use EduKSX\Core\Auth\Passkeys;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

/**
 * Fristen durchsetzen (TIM-P-04): Zeitdaten ganzer Jahre nach Ablauf der Frist, abgelaufene Geräte und zugestellte
 * Ereignisse. Vor dem Löschen hält eine Saldobuchung den Stand fest, damit laufende Salden gleich bleiben.
 */
class PruneExpired extends Command
{
    public const LAST_RUN = 'time.retention.last_run';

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
            'Arbeitsmodelle' => WorkSchedule::query()->where('valid_until', '<', $cutoff),
            'Zuordnungen' => SupervisorAssignment::query()->where('valid_until', '<', $cutoff),
            'Eingriffe in Zugänge' => AccountRecovery::query()->where('recovered_at', '<', Recovery::expiredBefore()),
            'Anträge auf Administration' => AdminRequest::query()->where('expires_at', '<=', now()),
            'Push-Adressen abgelaufener Geräte' => PushSubscription::query()->whereIn('device_session_id', DeviceSession::query()->where('expires_at', '<=', now())->select('id')),
            'Geräte' => DeviceSession::query()->where(fn ($query) => $query->where('expires_at', '<', now()->subDays((int) config('time.retention.device_session_days')))->orWhere('revoked_at', '<', now()->subDays((int) config('time.retention.device_session_days')))),
        ];
        DB::transaction(function () use ($queries, $isRun, $cutoff): void {
            if ($isRun) {
                foreach (User::query()->inOrganization()->where(fn ($query) => $query->whereNull('disabled_at')->orWhere('disabled_at', '>=', LocalTime::startOf($cutoff)))->get() as $user) {
                    RetentionCarry::hold($user, $cutoff);
                }
            }
            foreach ($queries as $label => $query) {
                $this->components->twoColumnDetail($label, (string) ($isRun ? $query->delete() : $query->count()));
            }
            $this->components->twoColumnDetail('Konten Ausgetretener', (string) $this->leavers($cutoff, $isRun));
            $events = DB::table('outbox_events')->where('occurred_at', '<', now()->subDays((int) config('time.retention.outbox_days')));
            $changes = DB::table('data_changes')->where('occurred_at', '<', LocalTime::startOf($cutoff));
            $this->components->twoColumnDetail('Änderungsverlauf', (string) ($isRun ? $changes->delete() : $changes->count()));
            $this->components->twoColumnDetail('Ereignisse', (string) ($isRun ? $events->delete() : $events->count()));
        });
        $copies = $this->backups($isRun);
        $this->components->twoColumnDetail('Sicherungen vor dem Start', (string) $copies);
        if ($isRun) {
            Cache::forever(self::LAST_RUN, now()->toIso8601ZuluString());   // Seite «System» warnt, wenn der Lauf ausbleibt
        }
        $this->components->info(($isRun ? 'Gelöscht' : 'Zu löschen').': Zeitdaten vor dem '.LocalTime::format($cutoff).'.');

        return self::SUCCESS;
    }

    /** Konten, die seit Ablauf der Frist gesperrt sind und keine Zeitdaten mehr haben, samt Arbeitsmodell und Saldo. */
    private function leavers(string $cutoff, bool $isRun): int
    {
        $ids = User::query()->inOrganization()->where('disabled_at', '<', LocalTime::startOf($cutoff))->pluck('id')
            ->reject(fn (string $id): bool => collect([Booking::class, BookingCorrection::class, Absence::class, MonthClosing::class, AnnualWorkEntry::class, AnnualPlan::class])
                ->contains(fn (string $model): bool => $model::query()->where('user_id', $id)->exists()));
        if ($isRun) {
            foreach ([BalanceAdjustment::class, VacationEntitlement::class, WorkSchedule::class, DeviceSession::class] as $model) {
                $model::query()->whereIn('user_id', $ids)->delete();
            }
            SupervisorAssignment::query()->where(fn ($query) => $query->whereIn('user_id', $ids)->orWhereIn('supervisor_id', $ids))->delete();
            $ids->each(fn (string $id): int => Passkeys::forgetAccount($id));
            $ids->each(fn (string $id): int => AccountManagement::forgetAccount($id));
            $ids->each(fn (string $id): int => PasskeyRequirement::forgetAccount($id));
            User::query()->whereIn('id', $ids)->delete();
        }

        return $ids->count();
    }

    /** Kopien der SQLite-Datei (docker/entrypoint.sh) enthalten auch schon Gelöschtes, darum gilt für sie eine kurze Frist. */
    private function backups(bool $isRun): int
    {
        $limit = now()->subDays((int) config('time.retention.backup_days'))->getTimestamp();
        $old = array_filter(File::glob(storage_path('app/backups/vor-start-*.sqlite')), fn (string $file): bool => File::lastModified($file) < $limit);
        if ($isRun) {
            File::delete($old);
        }

        return count($old);
    }
}
