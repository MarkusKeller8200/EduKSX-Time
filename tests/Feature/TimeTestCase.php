<?php

namespace Tests\Feature;

use App\Enums\EmploymentGroup;
use App\Enums\Role;
use App\Enums\ScheduleSource;
use App\Models\Booking;
use App\Models\BookingType;
use App\Models\SupervisorAssignment;
use App\Models\User;
use App\Models\WorkSchedule;
use App\Time\TimeAccount;
use Carbon\CarbonImmutable;
use EduKSX\Core\OrganizationContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/** Grundlage der Tests mit eingerichteter Schule; «heute» ist Dienstag, 12. Januar 2027. */
abstract class TimeTestCase extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->at('2027-01-12 08:00');
        $this->artisan('time:einrichten')->assertSuccessful();
        $this->withHeaders(['X-EduKSX-App' => 'time', 'Accept' => 'application/json']);
    }

    protected function tearDown(): void
    {
        OrganizationContext::set(null);
        parent::tearDown();
    }

    /** Uhr stellen, Ortszeit Zürich. */
    protected function at(string $local): void
    {
        $this->travelTo(CarbonImmutable::parse($local, 'Europe/Zurich')->utc());
    }

    protected function person(Role $role = Role::Reader, bool $hasSchedule = true, int $workload = 10000, string $from = '2027-01-01', EmploymentGroup $group = EmploymentGroup::Staff): User
    {
        $factory = User::factory()->role($role);
        $user = ($role === Role::Reader ? $factory : $factory->withTwoFactor())->create();
        if ($hasSchedule) {
            WorkSchedule::query()->create(['user_id' => $user->id, 'valid_from' => $from, 'employment_group' => $group, 'workload_basis_points' => $workload, 'workdays' => [1, 2, 3, 4, 5], 'source' => ScheduleSource::Manual]);
        }

        return $user;
    }

    protected function supervisorOf(User ...$members): User
    {
        $supervisor = User::factory()->withTwoFactor()->create(['name' => 'Sara Leitung']);
        foreach ($members as $member) {
            SupervisorAssignment::query()->create(['user_id' => $member->id, 'supervisor_id' => $supervisor->id, 'valid_from' => '2027-01-01']);
        }

        return $supervisor;
    }

    /** Anmelden; mit zweitem Faktor bestätigt, falls eingerichtet. */
    protected function signIn(User $user, bool $isConfirmed = true): static
    {
        $session = $isConfirmed && $user->hasTwoFactor() ? ['auth.second_factor_at' => now()->getTimestamp(), 'eduksx.step_up_at' => now()->getTimestamp()] : [];
        $this->flushSession();

        return $this->actingAs($user->fresh() ?? $user)->withSession($session);
    }

    /** @return TestResponse<Response> */
    protected function stamp(string $kind, string $local, ?string $id = null): TestResponse
    {
        $this->at($local);

        return $this->postJson('/api/v1/me/bookings', ['id' => $id ?? (string) Str::uuid7(), 'booking_kind' => $kind, 'booked_at' => now()->format('Y-m-d\TH:i:s\Z'), 'sent_at' => now()->format('Y-m-d\TH:i:s\Z')]);
    }

    /** Ganzer Arbeitstag direkt in der Datenbank. */
    protected function workday(User $user, string $date, string $from = '07:30', string $until = '16:24', string $breakFrom = '12:00', string $breakUntil = '12:30'): void
    {
        foreach (['clock_in' => $from, 'break_start' => $breakFrom, 'break_end' => $breakUntil, 'clock_out' => $until] as $kind => $time) {
            $at = CarbonImmutable::parse("{$date} {$time}", 'Europe/Zurich')->utc();
            Booking::query()->create(['user_id' => $user->id, 'booking_type_id' => BookingType::query()->value('id'), 'booking_kind' => $kind, 'booked_at' => $at, 'work_on' => $date, 'origin' => 'web', 'received_at' => $at]);
        }
    }

    protected function account(User $user): TimeAccount
    {
        return new TimeAccount($user->fresh() ?? $user);
    }
}
