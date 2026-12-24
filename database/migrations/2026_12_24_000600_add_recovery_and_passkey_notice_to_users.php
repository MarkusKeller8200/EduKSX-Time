<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Vier-Augen-Sperre beim Zurücksetzen (KONZEPT-ANMELDUNG §3c ZF6) und Hinweis auf neue Passkeys. */
return new class extends Migration
{
    public function up(): void
    {
        StrictSchema::addColumns('users', function (Blueprint $t) {
            $t->string('recovery_kind', 20)->nullable();
            $t->timestampTz('recovery_at')->nullable();
            $t->uuid('recovery_by_id')->nullable();
            $t->timestampTz('passkey_notice_at')->nullable();
        }, ['recovery_kind' => ['users_recovery_kind_check', "\"recovery_kind\" is null or \"recovery_kind\" in ('password', 'second_factor')"]]);
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn(['recovery_kind', 'recovery_at', 'recovery_by_id', 'passkey_notice_at']));
    }
};
