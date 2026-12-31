<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Zurücksetzen nach KONZEPT-ANMELDUNG §3c und PP6: was zuletzt am Zugang eines Kontos geändert wurde (#30). */
return new class extends Migration
{
    public function up(): void
    {
        StrictSchema::addColumns('users', function (Blueprint $t) {
            $t->timestampTz('factor_link_required_at')->nullable();
            $t->timestampTz('access_changed_at')->nullable();
            $t->timestampTz('email_changed_at')->nullable();
        });
        // Fremde Eingriffe der letzten 7 Tage: Ob es die E-Mail war, ist nicht festgehalten; im Zweifel ja
        DB::table('users')->whereNotNull('last_login_on')->whereExists(fn ($query) => $query->from('account_recoveries')
            ->whereColumn('user_id', 'users.id')->where('recovery_kind', 'password')->where('recovered_at', '>', now()->subDays(7)))->update(['email_changed_at' => now()]);
        // Vor diesem Stand zurückgesetzt und noch nicht neu eingerichtet: Auch hier genügt das Passwort allein nicht mehr
        DB::table('users')->whereNull('two_factor_confirmed_at')->whereExists(fn ($query) => $query->from('account_recoveries')
            ->whereColumn('user_id', 'users.id')->where('recovery_kind', 'second_factor'))
            ->whereRaw('not exists (select 1 from auth_passkeys where account_id = cast(users.id as varchar(36)))')->update(['factor_link_required_at' => now()]);
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn(['factor_link_required_at', 'access_changed_at', 'email_changed_at']));
    }
};
