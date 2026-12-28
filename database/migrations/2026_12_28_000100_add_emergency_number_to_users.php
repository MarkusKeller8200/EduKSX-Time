<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Zwei Notfallkonten je Schule (KONZEPT-ANMELDUNG NK1), nur mit `eduksx:notfallkonto` angelegt und geändert. */
return new class extends Migration
{
    public function up(): void
    {
        StrictSchema::addColumns('users', function (Blueprint $t) {
            $t->smallInteger('emergency_number')->nullable();
        });
        Schema::table('users', fn (Blueprint $t) => $t->unique(['organization_id', 'emergency_number']));
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->dropUnique(['organization_id', 'emergency_number']);
            $t->dropColumn('emergency_number');
        });
    }
};
