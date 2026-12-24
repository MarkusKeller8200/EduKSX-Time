<?php

namespace Database\Factories;

use App\Enums\Role;
use App\Models\User;
use App\Support\Organization;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<User> */
class UserFactory extends Factory
{
    /** Testschlüssel, nur für Tests und Demo. */
    public const SECRET = 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP';

    protected $model = User::class;

    public function definition(): array
    {
        return [
            'organization_id' => Organization::instanceId(),
            'name' => 'Lea Muster',
            'email' => Str::lower(Str::random(12)).'@schule.example',
            'password' => 'nur-fuer-tests-passwort',
            'role' => Role::Reader,
        ];
    }

    public function role(Role $role): static
    {
        return $this->state(['role' => $role]);
    }

    public function withTwoFactor(): static
    {
        return $this->state(['two_factor_secret' => self::SECRET, 'two_factor_confirmed_at' => now(), 'two_factor_recovery_codes' => []]);
    }
}
