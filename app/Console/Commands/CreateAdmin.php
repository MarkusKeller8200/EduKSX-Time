<?php

namespace App\Console\Commands;

use App\Auth\Recovery;
use App\Auth\SetupLink;
use App\Enums\RecoveryKind;
use App\Enums\Role;
use App\Models\User;
use App\Support\Organization;
use EduKSX\Core\Auth\LocalLogin;
use EduKSX\Core\Data\Actor;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class CreateAdmin extends Command
{
    protected $signature = 'time:admin-anlegen {email : E-Mail für die Anmeldung} {name : Name der Person}';

    protected $description = 'Erstes Konto der Administration anlegen; gibt den Link zum Setzen des Passworts aus';

    public function handle(): int
    {
        $data = ['email' => Str::lower(trim((string) $this->argument('email'))), 'name' => trim((string) $this->argument('name'))];
        $validator = Validator::make($data, ['email' => ['required', 'email', 'max:254'], 'name' => ['required', 'max:120']]);
        if ($validator->fails()) {
            $this->components->error(implode(' ', $validator->errors()->all()));

            return self::FAILURE;
        }
        $user = User::query()->where('email', $data['email'])->first();
        if ($user !== null && $user->role !== Role::Admin) {
            $this->components->error('Dieses Konto gibt es schon mit einer anderen Rolle. Bitte in der Administration ändern.');

            return self::FAILURE;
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
}
