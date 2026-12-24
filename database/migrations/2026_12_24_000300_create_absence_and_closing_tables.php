<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Abwesenheiten, Ferienguthaben, Saldobuchungen, Monatsabschluss und Jahresarbeitszeit (KONZEPT-TIME Schritte 2 bis 4).
| Abwesenheiten tragen nur eine Kategorie, nie eine Diagnose. Der Monatsabschluss hält die Werte ab dem Einreichen fest.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('absence_types', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('organization_id')->constrained()->restrictOnDelete();
            $t->string('type_key', 40);
            $t->string('name', 60);
            $t->boolean('counts_as_target')->default(true);
            $t->boolean('reduces_vacation')->default(false);
            $t->boolean('needs_approval')->default(true);
            $t->boolean('is_sensitive')->default(false);
            $t->integer('sort_order')->default(0);
            $t->boolean('is_active')->default(true);
            $this->audit($t);
            $t->unique(['organization_id', 'type_key']);
        });
        StrictSchema::harden('absence_types', [
            'absence_types_name_check' => 'length("name") between 1 and 60',
            'absence_types_target_check' => '"counts_as_target" in (0, 1)',
            'absence_types_vacation_check' => '"reduces_vacation" in (0, 1)',
            'absence_types_approval_check' => '"needs_approval" in (0, 1)',
            'absence_types_sensitive_check' => '"is_sensitive" in (0, 1)',
            'absence_types_active_check' => '"is_active" in (0, 1)',
        ]);

        Schema::create('absences', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $this->person($t);
            $t->foreignUuid('absence_type_id')->constrained()->restrictOnDelete();
            $t->date('valid_from');
            $t->date('valid_until');
            $t->string('half_day', 20)->nullable();
            $t->string('status', 20);
            $t->string('remark', 300)->nullable();
            $t->uuid('decided_by_id')->nullable()->index();
            $t->timestampTz('decided_at')->nullable();
            $t->string('decision_note', 500)->nullable();
            $this->audit($t);
            $t->index(['user_id', 'valid_from']);
            $t->index(['organization_id', 'status']);
            $t->index('absence_type_id');
        });
        StrictSchema::harden('absences', [
            'absences_period_check' => '"valid_until" >= "valid_from"',
            'absences_half_day_check' => '"half_day" is null or ("half_day" in (\'morning\', \'afternoon\') and "valid_from" = "valid_until")',
            'absences_status_check' => '"status" in (\'requested\', \'approved\', \'rejected\', \'recorded\', \'cancelled\')',
        ]);

        // Ferientage in Zehnteln, damit halbe Tage ganze Zahlen bleiben (nie float)
        Schema::create('vacation_entitlements', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $this->person($t);
            $t->integer('entitlement_year');
            $t->integer('entitlement_tenths');
            $t->integer('carried_over_tenths')->default(0);
            $this->audit($t);
            $t->unique(['user_id', 'entitlement_year']);
        });
        StrictSchema::harden('vacation_entitlements', [
            'vacation_entitlements_year_check' => '"entitlement_year" between 2000 and 2100',
            'vacation_entitlements_tenths_check' => '"entitlement_tenths" between 0 and 1000',
            'vacation_entitlements_carried_check' => '"carried_over_tenths" between -1000 and 1000',
        ]);

        Schema::create('balance_adjustments', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $this->person($t);
            $t->date('effective_on');
            $t->string('adjustment_kind', 20);
            $t->integer('minutes');
            $t->string('reason', 300);
            $this->audit($t);
            $t->index(['user_id', 'effective_on']);
        });
        StrictSchema::harden('balance_adjustments', [
            'balance_adjustments_kind_check' => '"adjustment_kind" in (\'opening\', \'correction\')',
            'balance_adjustments_minutes_check' => '"minutes" between -600000 and 600000',
        ]);

        Schema::create('month_closings', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $this->person($t);
            $t->date('month_on');
            $t->string('status', 20);
            $t->integer('target_minutes');
            $t->integer('actual_minutes');
            $t->integer('absence_minutes');
            $t->integer('adjustment_minutes');
            $t->integer('carried_minutes');
            $t->integer('total_minutes');
            $t->integer('vacation_taken_tenths');
            $t->integer('vacation_remaining_tenths');
            $t->timestampTz('submitted_at');
            $t->uuid('decided_by_id')->nullable()->index();
            $t->timestampTz('decided_at')->nullable();
            $t->string('decision_note', 500)->nullable();
            $this->audit($t);
            $t->unique(['user_id', 'month_on']);
            $t->index(['organization_id', 'status']);
        });
        StrictSchema::harden('month_closings', [
            'month_closings_status_check' => '"status" in (\'submitted\', \'approved\', \'returned\')',
        ]);

        // Jahresarbeitszeit der Lehrpersonen nach Berufsauftrag (TIM-F-17), je Schuljahr
        Schema::create('annual_plans', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $this->person($t);
            $t->date('starts_on');
            $t->date('ends_on');
            $t->integer('teaching_minutes');
            $t->integer('school_minutes');
            $t->integer('collaboration_minutes');
            $t->integer('training_minutes');
            $t->integer('carried_minutes')->default(0);
            $this->audit($t);
            $t->unique(['user_id', 'starts_on']);
        });
        StrictSchema::harden('annual_plans', [
            'annual_plans_period_check' => '"ends_on" > "starts_on"',
            'annual_plans_minutes_check' => '"teaching_minutes" >= 0 and "school_minutes" >= 0 and "collaboration_minutes" >= 0 and "training_minutes" >= 0',
        ]);

        Schema::create('annual_work_entries', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $this->person($t);
            $t->date('worked_on');
            $t->string('category', 20);
            $t->integer('minutes');
            $t->string('remark', 120)->nullable();
            $this->audit($t);
            $t->index(['user_id', 'worked_on']);
        });
        StrictSchema::harden('annual_work_entries', [
            'annual_work_entries_category_check' => '"category" in (\'teaching\', \'school\', \'collaboration\', \'training\')',
            'annual_work_entries_minutes_check' => '"minutes" between 1 and 6000',
        ]);

        // Ausgehende Ereignisse (time.month_closing.changed, KONZEPT-TIME §6): nur Kennungen, keine Personendaten
        Schema::create('outbox_events', function (Blueprint $t) {
            $t->id();
            $t->uuid('event_id')->unique();
            $t->uuid('organization_id')->index();
            $t->string('type', 120);
            $t->json('payload');
            $t->timestampTz('occurred_at');
            $t->timestampTz('delivered_at')->nullable()->index();
        });
        StrictSchema::harden('outbox_events', [
            'outbox_events_type_check' => 'length("type") between 5 and 120',
        ]);
    }

    public function down(): void
    {
        foreach (['outbox_events', 'annual_work_entries', 'annual_plans', 'month_closings', 'balance_adjustments', 'vacation_entitlements', 'absences', 'absence_types'] as $table) {
            Schema::dropIfExists($table);
        }
    }

    private function person(Blueprint $t): void
    {
        $t->foreignUuid('organization_id')->constrained()->restrictOnDelete();
        $t->foreignUuid('user_id')->constrained()->restrictOnDelete();
        $t->index('organization_id');
    }

    private function audit(Blueprint $t): void
    {
        $t->integer('lock_version')->default(1);
        $t->uuid('created_by_id')->nullable();
        $t->uuid('updated_by_id')->nullable();
        $t->timestampsTz();
    }
};
