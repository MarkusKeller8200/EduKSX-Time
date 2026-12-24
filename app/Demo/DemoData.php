<?php

namespace App\Demo;

use App\Enums\AbsenceStatus;
use App\Enums\AdjustmentKind;
use App\Enums\AnnualCategory;
use App\Enums\BookingKind;
use App\Enums\BookingOrigin;
use App\Enums\CalendarDayKind;
use App\Enums\EmploymentGroup;
use App\Enums\Role;
use App\Enums\ScheduleSource;
use App\Models\Absence;
use App\Models\AbsenceType;
use App\Models\AnnualPlan;
use App\Models\AnnualWorkEntry;
use App\Models\BalanceAdjustment;
use App\Models\Booking;
use App\Models\BookingType;
use App\Models\CalendarDay;
use App\Models\SupervisorAssignment;
use App\Models\User;
use App\Models\VacationEntitlement;
use App\Models\WorkSchedule;
use App\Support\Organization;
use App\Time\LocalTime;
use App\Time\MonthClosingService;
use App\Time\PublicHolidays;
use EduKSX\Core\Auth\RecoveryCodes;
use Illuminate\Support\Facades\DB;

/** Erfundene Schule: fünf Konten mit rund zwei Monaten Zeiten. Keine echten Personen, Adressen nur `.example`. */
final class DemoData
{
    public const PASSWORD = 'Muster-Stempeluhr-2027';

    /** Öffentlich bekannter Testschlüssel, nur für die Demo. */
    public const SECRET = 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP';

    public static function load(): void
    {
        DB::transaction(function (): void {
            $lea = self::user('Lea Muster', 'lea.muster', Role::Reader);
            $noah = self::user('Noah Beispiel', 'noah.beispiel', Role::Reader);
            $mia = self::user('Mia Vorlage', 'mia.vorlage', Role::Reader);
            $lead = self::user('Sara Leitung', 'sara.leitung', Role::Editor);
            self::user('Ada Admin', 'admin', Role::Admin);

            $today = LocalTime::today();
            $start = LocalTime::monthStart(LocalTime::addDays(LocalTime::monthStart($today), -40));
            PublicHolidays::store((int) substr($start, 0, 4));
            foreach ([[$lea, 10000, 'Schulverwaltung', [1, 2, 3, 4, 5]], [$noah, 6000, 'Hausdienst', [1, 2, 4]], [$lead, 8000, 'Leitung Schulverwaltung', [1, 2, 3, 4]]] as [$user, $workload, $title, $days]) {
                WorkSchedule::query()->create(['user_id' => $user->id, 'valid_from' => $start, 'employment_group' => EmploymentGroup::Staff, 'workload_basis_points' => $workload, 'job_title' => $title, 'workdays' => $days, 'daily_target_minutes' => 504, 'source' => ScheduleSource::Manual]);
                BalanceAdjustment::query()->create(['user_id' => $user->id, 'effective_on' => $start, 'adjustment_kind' => AdjustmentKind::Opening, 'minutes' => 270, 'reason' => 'Vortrag aus der bisherigen Liste']);
                foreach ([0, 1] as $offset) {
                    $year = (int) substr($start, 0, 4) + $offset;
                    VacationEntitlement::query()->create(['user_id' => $user->id, 'entitlement_year' => $year, 'entitlement_tenths' => 250, 'carried_over_tenths' => $offset === 0 ? 20 : 0]);
                }
            }
            foreach ([$lea, $noah, $mia] as $user) {
                SupervisorAssignment::query()->create(['user_id' => $user->id, 'supervisor_id' => $lead->id, 'valid_from' => $start]);
            }
            self::bookings($lea, $start, 0);
            self::bookings($noah, $start, 7);
            self::absences($lea, $noah);
            self::teacher($mia, $today);
            $month = LocalTime::monthStart($start);
            (new MonthClosingService)->submit($lea, $month);
        });
    }

    private static function user(string $name, string $local, Role $role): User
    {
        $needsFactor = $role !== Role::Reader;

        return User::query()->create([
            'organization_id' => Organization::instanceId(), 'name' => $name, 'email' => $local.'@schule.example', 'password' => self::PASSWORD, 'role' => $role,
            'two_factor_secret' => $needsFactor ? self::SECRET : null, 'two_factor_confirmed_at' => $needsFactor ? now() : null,
            'two_factor_recovery_codes' => $needsFactor ? RecoveryCodes::generate()['hashes'] : null,
        ]);
    }

    private static function bookings(User $user, string $start, int $shift): void
    {
        $types = BookingType::query()->orderBy('sort_order')->pluck('id')->all();
        foreach (LocalTime::range($start, LocalTime::addDays(LocalTime::today(), -1)) as $i => $date) {
            $workdays = $user->workSchedules()->value('workdays');
            $isFree = CalendarDay::query()->where('kind', CalendarDayKind::PublicHoliday)->where('starts_on', '<=', $date)->where('ends_on', '>=', $date)->exists();
            if (! in_array(LocalTime::weekday($date), $workdays, true) || $isFree) {
                continue;
            }
            $drift = ($i * 13 + $shift) % 23;   // fester Ablauf, damit die Demo jedes Mal gleich aussieht
            $type = $types[$i % 5 === 4 ? 1 : 0] ?? $types[0];
            foreach ([[BookingKind::ClockIn, 450 + $drift], [BookingKind::BreakStart, 720 + $drift % 9], [BookingKind::BreakEnd, 755 + $drift], [BookingKind::ClockOut, 995 + $drift * 2]] as [$kind, $minute]) {
                $at = LocalTime::startOf($date)->setTimezone(LocalTime::zone())->setTime(intdiv($minute, 60), $minute % 60)->utc();
                Booking::query()->create(['user_id' => $user->id, 'booking_type_id' => $type, 'booking_kind' => $kind, 'booked_at' => $at, 'work_on' => $date, 'origin' => BookingOrigin::App, 'received_at' => $at]);
            }
        }
    }

    private static function absences(User $lea, User $noah): void
    {
        $types = AbsenceType::query()->pluck('id', 'type_key');
        $next = LocalTime::addDays(LocalTime::today(), 8);
        Absence::query()->create(['user_id' => $noah->id, 'absence_type_id' => $types['ferien'], 'valid_from' => $next, 'valid_until' => LocalTime::addDays($next, 4), 'status' => AbsenceStatus::Requested]);
        Absence::query()->create(['user_id' => $lea->id, 'absence_type_id' => $types['weiterbildung'], 'valid_from' => LocalTime::addDays($next, 3), 'valid_until' => LocalTime::addDays($next, 3), 'status' => AbsenceStatus::Approved, 'decided_at' => now()]);
    }

    private static function teacher(User $mia, string $today): void
    {
        $year = (int) substr($today, 0, 4) - (substr($today, 5) < '08-01' ? 1 : 0);
        WorkSchedule::query()->create(['user_id' => $mia->id, 'valid_from' => "{$year}-08-01", 'employment_group' => EmploymentGroup::Teacher, 'workload_basis_points' => 10000, 'job_title' => 'Lehrperson', 'workdays' => [1, 2, 3, 4, 5], 'source' => ScheduleSource::Manual]);
        AnnualPlan::query()->create(['user_id' => $mia->id, 'starts_on' => "{$year}-08-01", 'ends_on' => ($year + 1).'-07-31', 'teaching_minutes' => 97440, 'school_minutes' => 3600, 'collaboration_minutes' => 3000, 'training_minutes' => 1800]);
        foreach ([[2, AnnualCategory::Teaching, 480], [3, AnnualCategory::Collaboration, 90], [6, AnnualCategory::Teaching, 510], [8, AnnualCategory::School, 120], [12, AnnualCategory::Training, 240]] as [$ago, $category, $minutes]) {
            AnnualWorkEntry::query()->create(['user_id' => $mia->id, 'worked_on' => LocalTime::addDays($today, -$ago), 'category' => $category, 'minutes' => $minutes]);
        }
    }
}
