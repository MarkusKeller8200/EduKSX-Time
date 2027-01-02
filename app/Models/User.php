<?php

namespace App\Models;

use App\Auth\AddressChange;
use App\Auth\SecondFactor;
use App\Enums\Role;
use App\Models\Concerns\TracksAuthor;
use App\Support\Organization as CurrentOrganization;
use App\Time\LocalTime;
use Carbon\CarbonImmutable;
use Database\Factories\UserFactory;
use EduKSX\Core\Auth\Passkeys;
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
 * @property CarbonImmutable|null $passkey_notice_at
 * @property string|null $last_login_on
 * @property CarbonImmutable|null $disabled_at
 * @property int|null $emergency_number
 * @property CarbonImmutable|null $factor_link_required_at
 * @property CarbonImmutable|null $access_changed_at
 * @property CarbonImmutable|null $email_changed_at
 * @property string|null $previous_email
 * @property CarbonImmutable|null $email_unconfirmed_since
 * @property string|null $email_changed_by_id
 * @property CarbonImmutable|null $role_changed_at
 * @property string|null $lock_reason
 * @property int $lock_version
 */
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasUuids, OptimisticLocking, RecordsDataChanges, TracksAuthor;

    /** Zusätzliche Rolle aus einer gültigen Zuordnung als vorgesetzte Person. */
    public const SUPERVISOR = 'supervisor';

    /** Feste Rolle der zwei Notfallkonten, ohne Rechte an Zeiten, Personen und Konten. */
    public const EMERGENCY = 'emergency';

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
            'passkey_notice_at' => 'immutable_datetime',
            'disabled_at' => 'immutable_datetime',
            'emergency_number' => 'integer',
            'factor_link_required_at' => 'immutable_datetime',
            'access_changed_at' => 'immutable_datetime',
            'email_changed_at' => 'immutable_datetime',
            'email_unconfirmed_since' => 'immutable_datetime',
            'role_changed_at' => 'immutable_datetime',
        ];
    }

    /**
     * Konten der Personen dieser Schule, ohne die Notfallkonten: Sie erscheinen in keiner Liste und lassen sich dort nicht ändern.
     *
     * @param  Builder<static>  $query
     */
    public function scopeInOrganization(Builder $query): void
    {
        $query->where($query->qualifyColumn('organization_id'), CurrentOrganization::id())->whereNull($query->qualifyColumn('emergency_number'));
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

    /** Konto zur eingegebenen Adresse; die bisherige gilt, bis die neue bestätigt ist. */
    public static function findByEmail(string $email): ?self
    {
        return self::query()->where('email', $email)->first() ?? self::query()->where('previous_email', $email)->first();
    }

    /** Adresse für Links, die ein Konto öffnen: die bisherige, bis die neue bestätigt ist ({@see AddressChange}). */
    public function trustedEmail(): string
    {
        return $this->previous_email ?? $this->email;
    }

    public function isActive(): bool
    {
        return $this->disabled_at === null;
    }

    /** Eines der zwei Notfallkonten (KONZEPT-ANMELDUNG NK1); gehört keiner Person. */
    public function isEmergency(): bool
    {
        return $this->emergency_number !== null;
    }

    public function roleLabel(): string
    {
        return $this->isEmergency() ? 'Notfallkonto' : $this->role->label();
    }

    /** Zweiter Faktor eingerichtet: Authenticator-App oder Passkey. */
    public function hasTwoFactor(): bool
    {
        return $this->hasTotp() || $this->hasPasskey();
    }

    /** Code der Authenticator-App eingerichtet und bestätigt. */
    public function hasTotp(): bool
    {
        return $this->two_factor_secret !== null && $this->two_factor_confirmed_at !== null;
    }

    public function hasPasskey(): bool
    {
        return array_key_exists('has_passkey', $this->attributes) ? (bool) $this->attributes['has_passkey'] : Passkeys::available() && Passkeys::count($this->id) > 0;
    }

    /**
     * Für Listen: ob ein Passkey besteht, in derselben Abfrage; nie Anzahl, Bezeichnung oder Nutzung (PK4).
     *
     * @param  Builder<static>  $query
     */
    public function scopeWithPasskeyState(Builder $query): void
    {
        $query->select('users.*')->selectRaw('exists (select 1 from '.Passkeys::TABLE.' where account_id = cast(users.id as varchar(36))) as has_passkey');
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

    /** Führte seit diesem Zeitpunkt mindestens eine Person? */
    public function wasSupervisorSince(CarbonImmutable $since): bool
    {
        return SupervisorAssignment::query()->withoutGlobalScope('organization')->where('organization_id', $this->organization_id)->where('supervisor_id', $this->id)
            ->where('valid_from', '<=', LocalTime::today())
            ->where(fn ($q) => $q->whereNull('valid_until')->orWhere('valid_until', '>=', $since->setTimezone(LocalTime::zone())->toDateString()))
            ->exists();
    }

    /** Rollen mit Rechten über die eigenen Zeiten hinaus verlangen einen zweiten Faktor. */
    public function needsTwoFactor(): bool
    {
        return $this->isEmergency() || $this->role !== Role::Reader || $this->isSupervisor();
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
        if ($this->isEmergency()) {
            return SecondFactor::confirmed() ? [self::EMERGENCY] : [];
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
