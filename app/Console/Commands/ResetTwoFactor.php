<?php

namespace App\Console\Commands;

use App\Auth\Recovery;
use App\Auth\SetupLink;
use App\Models\User;
use EduKSX\Core\Auth\LocalLogin;
use EduKSX\Core\Data\Actor;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class ResetTwoFactor extends Command
{
    protected $signature = 'time:zweiten-faktor-zuruecksetzen {email} {--force : ohne Rückfrage}';

    protected $description = 'Zweiten Faktor eines Kontos zurücksetzen, z. B. nach dem Verlust des Handys';

    public function handle(): int
    {
        $user = User::query()->where('email', Str::lower(trim((string) $this->argument('email'))))->whereNull('emergency_number')->first();
        if ($user === null) {
            $this->components->error('Kein Konto mit dieser Adresse.');

            return self::FAILURE;
        }
        if (! $this->option('force') && ! $this->components->confirm('Identität geprüft und zweiten Faktor wirklich zurücksetzen?')) {
            return self::FAILURE;
        }
        Recovery::resetSecondFactor($user, null);
        LocalLogin::log('mfa.reset', $user->organization_id, Actor::console(), ['user_id' => $user->id]);
        $this->components->info('Zurückgesetzt. Mit diesem Link und ihrem Passwort richtet die Person ihn neu ein (gültig '.config('time.accounts.setup_link_hours').' Stunden, bitte persönlich übergeben):');
        $this->line(SetupLink::forSecondFactor($user));

        return self::SUCCESS;
    }
}
