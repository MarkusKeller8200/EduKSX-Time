<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Anträge auf die Rolle «Administration», die eine zweite Person bestätigt (#30); nach dem Entscheid gelöscht. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('admin_requests', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('organization_id')->constrained()->restrictOnDelete();
            $t->foreignUuid('user_id')->unique()->constrained()->cascadeOnDelete();
            $t->foreignUuid('requested_by_id')->constrained('users')->cascadeOnDelete();
            $t->string('access_version', 64);
            $t->timestampTz('expires_at')->index();
            $t->integer('lock_version')->default(1);
            $t->uuid('created_by_id')->nullable();
            $t->uuid('updated_by_id')->nullable();
            $t->timestampsTz();
            $t->index('organization_id');
            $t->index('requested_by_id');
        });
        StrictSchema::harden('admin_requests', ['admin_requests_person_check' => '"user_id" <> "requested_by_id"']);
    }

    public function down(): void
    {
        Schema::dropIfExists('admin_requests');
    }
};
