<?php

namespace App\Providers;

use App\Auth\Accounts;
use App\Auth\ManagedUsers;
use App\Data\TimeTables;
use App\Models\User;
use App\Support\CurrentUser;
use App\Support\InstanceSettings;
use App\Support\MailDelivery;
use Carbon\CarbonImmutable;
use EduKSX\Core\Access\Abilities;
use EduKSX\Core\Accounts\ManagedAccounts;
use EduKSX\Core\Accounts\PasskeyAccounts;
use EduKSX\Core\Accounts\PasskeyRequirementChanged;
use EduKSX\Core\Auth\LocalLogin;
use EduKSX\Core\Data\DataChanges;
use EduKSX\Core\Data\DataClasses;
use EduKSX\Core\Data\Descriptions;
use EduKSX\Core\Data\Purposes;
use EduKSX\Core\Database\TableKinds;
use EduKSX\Core\Federation\Federation;
use EduKSX\Core\Settings\Settings;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(ManagedAccounts::class, ManagedUsers::class);
        $this->app->bind(PasskeyAccounts::class, ManagedUsers::class);
        $this->app->afterResolving(Settings::class, function (Settings $settings): void {
            LocalLogin::register($settings);
            InstanceSettings::define($settings);
        });
    }

    public function boot(): void
    {
        Date::use(CarbonImmutable::class);
        DB::prohibitDestructiveCommands($this->app->isProduction());

        TableKinds::define(TimeTables::kinds());
        DataClasses::define(TimeTables::classes());
        Descriptions::define(TimeTables::descriptions());
        Purposes::define(TimeTables::purposes());

        Federation::accountsUsing(new Accounts);
        if (! MailDelivery::isConfigured()) {
            // Ohne Mailserver kämen die Links zum Einrichten nie an: Dann schaltet der tägliche Lauf die Passkey-Pflicht nicht ein
            config(['eduksx.auth.passkey_required' => false]);
        }
        Event::listen(function (PasskeyRequirementChanged $event): void {
            User::query()->whereNull('disabled_at')->whereNull('emergency_number')->lazyById()
                ->each(fn (User $user) => MailDelivery::notify($user, $event->on ? 'passkey_required' : 'passkey_optional'));
        });
        DataChanges::resolveActorUsing(CurrentUser::actor(...));
        Abilities::registerGates(fn (mixed $user): array => $user instanceof User ? $user->roleNames() : []);

        RateLimiter::for('login', fn (Request $request): Limit => Limit::perMinute(20)->by('login:'.$request->ip()));
        // Einrichten braucht rund zehn Anfragen, am Stichtag viele Personen hinter einer Adresse; Geheimnisse begrenzt der Core je Konto und Link
        RateLimiter::for('passkey-setup', fn (Request $request): array => [Limit::perMinute(30)->by('passkey-setup:'.$request->session()->getId()), Limit::perMinute(300)->by('passkey-setup:'.$request->ip())]);
        // Je Person bzw. Gerät; eine Schule teilt sich oft eine IP-Adresse
        RateLimiter::for('stamping', fn (Request $request): Limit => Limit::perMinute(60)->by('stamping:'.(CurrentUser::id() ?? $request->ip())));
        RateLimiter::for('api', fn (Request $request): Limit => Limit::perMinute((int) config('eduksx.rate_limit.api'))->by('api:'.(CurrentUser::id() ?? $request->ip())));
    }
}
