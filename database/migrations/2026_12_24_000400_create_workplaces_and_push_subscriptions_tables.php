<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Arbeitsorte der Schule (TIM-F-19) und Push-Adressen für Mittagshinweise (TIM-F-18). Standorte von Personen kommen nie
| in die Datenbank: Das Gerät vergleicht seine Position selbst mit den Arbeitsorten (TIM-NF-04).
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workplaces', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('organization_id')->constrained()->restrictOnDelete();
            $t->string('name', 80);
            $t->integer('latitude_e6');
            $t->integer('longitude_e6');
            $t->integer('radius_meters');
            $t->boolean('is_active')->default(true);
            $t->integer('lock_version')->default(1);
            $t->uuid('created_by_id')->nullable();
            $t->uuid('updated_by_id')->nullable();
            $t->timestampsTz();
            $t->unique(['organization_id', 'name']);
        });
        StrictSchema::harden('workplaces', [
            'workplaces_name_check' => 'length("name") between 1 and 80',
            'workplaces_latitude_check' => '"latitude_e6" between -90000000 and 90000000',
            'workplaces_longitude_check' => '"longitude_e6" between -180000000 and 180000000',
            'workplaces_radius_check' => '"radius_meters" between 50 and 1000',
        ]);

        // Gehört zur Gerätesitzung und endet mit ihr
        Schema::create('push_subscriptions', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('organization_id')->constrained()->restrictOnDelete();
            $t->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $t->foreignUuid('device_session_id')->unique()->constrained()->cascadeOnDelete();
            $t->text('endpoint');
            $t->string('endpoint_hash', 64)->unique();
            $t->text('public_key');
            $t->text('auth_token');
            $t->integer('lunch_minute');
            $t->integer('lunch_length_minutes');
            $t->boolean('has_sound');
            $t->date('start_sent_on')->nullable();
            $t->uuid('end_sent_booking_id')->nullable();
            $t->integer('lock_version')->default(1);
            $t->uuid('created_by_id')->nullable();
            $t->uuid('updated_by_id')->nullable();
            $t->timestampsTz();
            $t->index('organization_id');
            $t->index('user_id');
        });
        StrictSchema::harden('push_subscriptions', [
            'push_subscriptions_minute_check' => '"lunch_minute" between 705 and 750',
            'push_subscriptions_length_check' => '"lunch_length_minutes" between 30 and 60',
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('push_subscriptions');
        Schema::dropIfExists('workplaces');
    }
};
