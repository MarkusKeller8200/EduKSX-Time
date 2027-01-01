<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Passkey-Pflicht (KONZEPT-ANMELDUNG §3d; #30): Sperre ohne Passkey benennen, Wechsel der Rechte getrennt von Sperren festhalten. */
return new class extends Migration
{
    public function up(): void
    {
        StrictSchema::addColumns('users', function (Blueprint $t) {
            $t->string('lock_reason', 20)->nullable();
            $t->timestampTz('role_changed_at')->nullable();
        });
        // Bisher stand beides in einem Feld; im Zweifel war es ein Wechsel der Rechte
        DB::table('users')->where('access_changed_at', '>', now()->subDays(7))->update(['role_changed_at' => DB::raw('access_changed_at')]);
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn(['lock_reason', 'role_changed_at']));
    }
};
