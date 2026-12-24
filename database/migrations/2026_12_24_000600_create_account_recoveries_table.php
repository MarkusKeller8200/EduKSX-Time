<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Vier-Augen-Sperre beim Zurücksetzen (KONZEPT-ANMELDUNG §3c ZF2, ZF6) und Hinweis auf neue Passkeys. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('account_recoveries', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('organization_id')->constrained()->restrictOnDelete();
            $t->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $t->string('recovery_kind', 20);
            $t->timestampTz('recovered_at');
            $t->integer('lock_version')->default(1);
            $t->uuid('created_by_id')->nullable();
            $t->uuid('updated_by_id')->nullable();
            $t->timestampsTz();
            $t->index('organization_id');
            $t->index(['user_id', 'recovered_at']);
            $t->index('recovered_at');
        });
        StrictSchema::harden('account_recoveries', [
            'account_recoveries_kind_check' => '"recovery_kind" in (\'password\', \'second_factor\', \'admin_revoked\', \'admin_granted\')',
        ]);
        StrictSchema::addColumns('users', function (Blueprint $t) {
            $t->timestampTz('passkey_notice_at')->nullable();
        });
        // Begonnene, nie bestätigte Schlüssel der Authenticator-App: Sie liegen neu nur noch in der Sitzung
        DB::table('users')->whereNull('two_factor_confirmed_at')->whereNotNull('two_factor_secret')->update(['two_factor_secret' => null, 'two_factor_last_step' => null]);
    }

    public function down(): void
    {
        Schema::dropIfExists('account_recoveries');
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('passkey_notice_at'));
    }
};
