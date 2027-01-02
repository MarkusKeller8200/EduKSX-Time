<?php

namespace App\Console\Commands;

use App\Auth\AdminRequests;
use App\Auth\Recovery;
use App\Auth\SetupLink;
use App\Enums\RecoveryKind;
use App\Enums\Role;
use App\Models\User;
use App\Support\Organization;
use EduKSX\Core\Auth\LocalLogin;
use EduKSX\Core\Data\Actor;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class CreateAdmin extends Command
{
    protected $signature = 'time:admin-anlegen {email : E-Mail für die Anmeldung} {name : Name der Person}';

    protected $description = 'Konto der Administration anlegen (gibt den Link zum Setzen des Passworts aus) oder einem bestehenden Konto die Rolle erteilen';

    public function handle(): int
    {
        $data = ['email' => Str::lower(trim((string) $this->argument('email'))), 'name' => trim((string) $this->argument('name'))];
        $validator = Validator::make($data, ['email' => ['required', 'email', 'max:254'], 'name' => ['required', 'max:120']]);
        if ($validator->fails()) {
            $this->components->error(implode(' ', $validator->errors()->all()));

            return self::FAILURE;
        }
        if (User::query()->where('previous_email', $data['email'])->exists()) {
            $this->components->error('Diese E-Mail gehört noch zu einem Konto, dessen neue E-Mail nicht bestätigt ist.');

            return self::FAILURE;
        }
        $user = User::query()->where('email', $data['email'])->first();
        if ($user !== null && $user->role !== Role::Admin) {
            return $this->promote($user);
        }
        if ($user === null) {
            $user = User::query()->create([...$data, 'organization_id' => Organization::instanceId(), 'role' => Role::Admin, 'password' => Str::random(64)]);
            LocalLogin::log('account.created', $user->organization_id, Actor::console(), ['user_id' => $user->id, 'role' => 'admin']);
        }
        Recovery::record($user, RecoveryKind::Password, null);
        LocalLogin::log('account.setup_link', $user->organization_id, Actor::console(), ['user_id' => $user->id]);
        $this->components->info('Passwort setzen (gültig '.config('time.accounts.setup_link_hours').' Stunden, nur einmal verwendbar):');
        $this->line(SetupLink::for($user));

        return self::SUCCESS;
    }

    /** Ohne zweite Person in der Anwendung, z. B. wenn nur eine Person die Rolle hat (AdminRequests). */
    private function promote(User $user): int
    {
        if ($user->isEmergency() || ! $user->isActive() || ! $user->hasTwoFactor()) {
            $this->components->error('Die Rolle erhält nur ein aktives Konto einer Person mit eingerichtetem zweitem Faktor.');

            return self::FAILURE;
        }
        if (! $this->components->confirm("Konto «{$user->name}» ({$user->email}, {$user->roleLabel()}) wirklich die Rolle «Administration» geben? Bitte zuerst persönlich prüfen, dass die Person selbst Zugang hat.")) {
            return self::FAILURE;
        }
        DB::transaction(function () use ($user): void {
            AdminRequests::grant(User::query()->lockForUpdate()->findOrFail($user->id));
            LocalLogin::log('account.role_changed', $user->organization_id, Actor::console(), ['user_id' => $user->id, 'role' => 'admin']);
        });
        $this->components->info('Rolle erteilt. Die Person meldet sich neu an.');

        return self::SUCCESS;
    }
}
