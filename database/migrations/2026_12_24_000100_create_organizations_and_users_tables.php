<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Organisation und lokale Konten. Personen und Konten führen später connect und ident; bis dahin hält das Modul die
| Stammdaten befristet selbst, mit platform_id (EduKSX-Architektur, MODULE-UEBERSICHT).
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('organizations', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->string('name', 120);
            $t->uuid('platform_id')->nullable()->unique();
            $t->integer('lock_version')->default(1);
            $t->uuid('created_by_id')->nullable();
            $t->uuid('updated_by_id')->nullable();
            $t->timestampsTz();
        });
        StrictSchema::harden('organizations', [
            'organizations_name_check' => 'length("name") between 1 and 120',
        ]);

        Schema::create('users', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('organization_id')->constrained()->restrictOnDelete();
            $t->uuid('platform_id')->nullable();
            $t->string('name', 120);
            $t->string('email', 254)->unique();
            $t->string('password', 255);
            $t->string('role', 20);
            $t->text('two_factor_secret')->nullable();
            $t->text('two_factor_recovery_codes')->nullable();
            $t->timestampTz('two_factor_confirmed_at')->nullable();
            $t->integer('two_factor_last_step')->nullable();
            $t->date('last_login_on')->nullable();
            $t->timestampTz('disabled_at')->nullable();
            $t->integer('lock_version')->default(1);
            $t->uuid('created_by_id')->nullable();
            $t->uuid('updated_by_id')->nullable();
            $t->timestampsTz();
            $t->index(['organization_id', 'name']);
            $t->unique(['organization_id', 'platform_id']);
        });
        StrictSchema::harden('users', [
            'users_role_check' => '"role" in (\'reader\', \'editor\', \'admin\')',
            'users_name_check' => 'length("name") between 1 and 120',
            'users_email_check' => 'length("email") between 3 and 254',
        ]);

        // Gerätesitzung fürs Stempeln (TI4): nur Hash des Schlüssels, keine Gerätekennung ausser der Installations-ID
        Schema::create('device_sessions', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('organization_id')->constrained()->restrictOnDelete();
            $t->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $t->uuid('installation_id');
            $t->string('label', 40);
            $t->string('token_hash', 64)->unique();
            $t->date('last_used_on')->nullable();
            $t->timestampTz('expires_at');
            $t->timestampTz('revoked_at')->nullable();
            $t->integer('lock_version')->default(1);
            $t->uuid('created_by_id')->nullable();
            $t->uuid('updated_by_id')->nullable();
            $t->timestampsTz();
            $t->index('organization_id');
            $t->index(['user_id', 'revoked_at']);
            $t->index('expires_at');
        });
        StrictSchema::harden('device_sessions', [
            'device_sessions_label_check' => 'length("label") between 1 and 40',
            'device_sessions_token_check' => 'length("token_hash") = 64',
        ]);

        // Vorgesetzte Person je Mitarbeitende:r, mit Gültigkeit (TI7)
        Schema::create('supervisor_assignments', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('organization_id')->constrained()->restrictOnDelete();
            $t->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $t->foreignUuid('supervisor_id')->constrained('users')->restrictOnDelete();
            $t->date('valid_from');
            $t->date('valid_until')->nullable();
            $t->integer('lock_version')->default(1);
            $t->uuid('created_by_id')->nullable();
            $t->uuid('updated_by_id')->nullable();
            $t->timestampsTz();
            $t->index('organization_id');
            $t->index(['user_id', 'valid_from']);
            $t->index(['supervisor_id', 'valid_from']);
        });
        StrictSchema::harden('supervisor_assignments', [
            'supervisor_assignments_self_check' => '"supervisor_id" <> "user_id"',
            'supervisor_assignments_period_check' => '"valid_until" is null or "valid_until" >= "valid_from"',
        ]);
    }

    public function down(): void
    {
        foreach (['supervisor_assignments', 'device_sessions', 'users', 'organizations'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
