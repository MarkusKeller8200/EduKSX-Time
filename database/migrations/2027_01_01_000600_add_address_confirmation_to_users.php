<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Bisherige E-Mail, bis die neue bestätigt ist (KONZEPT-ANMELDUNG ZF5, PP6; #38, Auflage 55). Änderungen von vorher bleiben, wie sie
 * sind: Die frühere Adresse ist nicht bekannt.
 */
return new class extends Migration
{
    public function up(): void
    {
        StrictSchema::addColumns('users', function (Blueprint $t) {
            $t->string('previous_email', 254)->nullable()->unique();
            $t->timestampTz('email_unconfirmed_since')->nullable();
            $t->uuid('email_changed_by_id')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->dropUnique(['previous_email']));
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn(['previous_email', 'email_unconfirmed_since', 'email_changed_by_id']));
    }
};
