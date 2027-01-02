<?php

namespace App\Console\Commands;

use App\Auth\AddressChange;
use App\Models\User;
use EduKSX\Core\Data\Actor;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Letzter Weg, wenn das bisherige Postfach nicht mehr besteht und keine andere Person der Administration bestätigen kann. */
class ConfirmEmail extends Command
{
    protected $signature = 'time:email-bestaetigen {email : neue E-Mail des Kontos}';

    protected $description = 'Neue E-Mail eines Kontos bestätigen, wenn es in der Anwendung niemand kann';

    public function handle(): int
    {
        $user = User::query()->where('email', Str::lower(trim((string) $this->argument('email'))))->whereNotNull('previous_email')->first();
        if ($user === null) {
            $this->components->error('Kein Konto mit dieser neuen E-Mail, das auf eine Bestätigung wartet.');

            return self::FAILURE;
        }
        if (! $this->components->confirm("Gehört {$user->email} wirklich «{$user->name}»? Bitte zuerst persönlich oder mit einem Rückruf auf eine schon bekannte Nummer prüfen, nicht bei der Person, die die E-Mail geändert hat.")) {
            return self::FAILURE;
        }
        DB::transaction(fn () => AddressChange::confirm(User::query()->lockForUpdate()->findOrFail($user->id), Actor::console()));
        $this->components->info('Bestätigt. Links und Meldungen gehen ab jetzt an die neue E-Mail.');

        return self::SUCCESS;
    }
}
