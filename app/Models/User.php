<?php

namespace App\Models;

use App\Auth\SecondFactor;
use App\Enums\Role;
use App\Models\Concerns\TracksAuthor;
use App\Support\Organization as CurrentOrganization;
use App\Time\LocalTime;
use Carbon\CarbonImmutable;
use Database\Factories\UserFactory;
use EduKSX\Core\Data\RecordsDataChanges;
use EduKSX\Core\Eloquent\OptimisticLocking;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;

/**
 * Lokales Konto (KONZEPT-ANMELDUNG, Modus local). Eine Rolle je Konto; «vorgesetzt» folgt aus SupervisorAssignment.
 * Geprüft wird immer das Recht (Gate), nie die Rolle.
 *
 * @property string $id
 * @property string $organization_id
 * @property string|null $platform_id
 * @property string $name
 * @property string $email
 * @property string $password
 * @property Role $role
 * @property string|null $two_factor_secret
 * @property list<string>|null $two_factor_recovery_codes
 * @property CarbonImmutable|null $two_factor_confirmed_at
 * @property int|null $two_factor_last_step
 * @property string|null $last_login_on
 * @property CarbonImmutable|null $disabled_at
 * @property int $lock_version
 */
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasUuids, OptimisticLocking, RecordsDataChanges, TracksAuthor;

    /** Zusätzliche Rolle aus einer gültigen Zuordnung als vorgesetzte Person. */
    public const SUPERVISOR = 'supervisor';

    protected $guarded = [];

    protected $attributes = ['lock_version' => 1];

    protected $hidden = ['password', 'two_factor_secret', 'two_factor_recovery_codes'];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'role' => Role::class,
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery_codes' => 'array',
            'two_factor_confirmed_at' => 'immutable_datetime',
            'disabled_at' => 'immutable_datetime',
        ];
    }

    /** @param Builder<static> $query */
    public function scopeInOrganization(Builder $query): void
    {
        $query->where($query->qualifyColumn('organization_id'), CurrentOrganization::id());
    }

    /** @return HasMany<WorkSchedule, $this> */
    public function workSchedules(): HasMany
    {
        return $this->hasMany(WorkSchedule::class)->orderByDesc('valid_from');
    }

    /** @return HasMany<SupervisorAssignment, $this> */
    public function supervisorAssignments(): HasMany
    {
        return $this->hasMany(SupervisorAssignment::class)->orderByDesc('valid_from');
    }

    public function isActive(): bool
    {
        return $this->disabled_at === null;
    }

    public function hasTwoFactor(): bool
    {
        return $this->two_factor_secret !== null && $this->two_factor_confirmed_at !== null;
    }

    /** Führt heute mindestens eine Person? */
    public function isSupervisor(): bool
    {
        return once(fn (): bool => SupervisorAssignment::query()->withoutGlobalScope('organization')
            ->where('organization_id', $this->organization_id)->where('supervisor_id', $this->id)
            ->where('valid_from', '<=', LocalTime::today())
            ->where(fn ($q) => $q->whereNull('valid_until')->orWhere('valid_until', '>=', LocalTime::today()))
            ->exists());
    }

    /** Rollen mit Rechten über die eigenen Zeiten hinaus verlangen einen zweiten Faktor. */
    public function needsTwoFactor(): bool
    {
        return $this->role !== Role::Reader || $this->isSupervisor();
    }

    /**
     * Wirksame Rollen dieser Anfrage: ohne bestätigten zweiten Faktor nur die eigenen Zeiten.
     *
     * @return list<string>
     */
    public function roleNames(): array
    {
        if (! $this->isActive()) {
            return [];
        }
        $roles = [Role::Reader->value];
        if (SecondFactor::confirmed()) {
            $roles[] = $this->role->value;
            if ($this->isSupervisor()) {
                $roles[] = self::SUPERVISOR;
            }
        }

        return array_values(array_unique($roles));
    }
}
