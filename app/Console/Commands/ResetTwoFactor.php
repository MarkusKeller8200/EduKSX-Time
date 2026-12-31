<?php

namespace App\Console\Commands;

use App\Auth\FactorResets;
use App\Auth\PasskeyDuty;
use App\Auth\Recovery;
use App\Auth\SetupLink;
use App\Models\User;
use EduKSX\Core\Auth\LocalLogin;
use EduKSX\Core\Data\Actor;
use EduKSX\Core\Problem\ProblemException;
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
        if (FactorResets::byMail()) {
            // sonst fehlten der Code und die Meldungen, und ein offener Antrag gälte daneben weiter
            $this->components->error("Mailserver und Funktionsadresse sind eingerichtet. Bitte: php artisan eduksx:zweiter-faktor {$user->id} --organisation={$user->organization_id} --auftrag=<nummer> --kuerzel=<kürzel>; danach führt eine zweite Person denselben Befehl mit ihrem Kürzel und --bestaetigen aus.");

            return self::FAILURE;
        }
        if (PasskeyDuty::applies($user)) {
            // der Link dieses Befehls öffnete nichts: Den ersten Passkey gibt nur der Core frei
            $this->components->error('Die Passkey-Pflicht gilt. Bitte zuerst Mailserver und EDUKSX_ACCOUNT_CONTACT einrichten oder die Pflicht ausschalten: php artisan eduksx:passkey-pflicht off --auftrag=<nummer> --kuerzel=<kürzel>, danach eine zweite Person mit ihrem Kürzel und --bestaetigen');

            return self::FAILURE;
        }
        try {
            Recovery::assertAddressSettled($user);
        } catch (ProblemException $e) {
            $this->components->error($e->getMessage());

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
