<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Regeln, Arbeitsmodell, Kalender und Buchungen (KONZEPT-TIME §6). Regeln und Arbeitsmodelle tragen eine Gültigkeit,
| damit eine Änderung vergangene Monate nicht verändert. Buchungen werden nie überschrieben: Storno bzw. Korrektur mit
| Verweis (TIM-NF-02).
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('working_time_rules', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $this->organization($t);
            $t->date('valid_from');
            $t->integer('daily_target_minutes');
            $t->json('break_steps');
            $t->integer('undo_seconds');
            $t->integer('max_backdate_days');
            $this->audit($t);
            $t->unique(['organization_id', 'valid_from']);
        });
        StrictSchema::harden('working_time_rules', [
            'working_time_rules_target_check' => '"daily_target_minutes" between 1 and 1440',
            'working_time_rules_undo_check' => '"undo_seconds" between 0 and 3600',
            'working_time_rules_backdate_check' => '"max_backdate_days" between 0 and 62',
        ]);

        Schema::create('booking_types', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $this->organization($t);
            $t->string('type_key', 40);
            $t->string('name', 60);
            $t->string('symbol', 20);
            $t->integer('sort_order')->default(0);
            $t->boolean('is_active')->default(true);
            $this->audit($t);
            $t->unique(['organization_id', 'type_key']);
        });
        StrictSchema::harden('booking_types', [
            'booking_types_name_check' => 'length("name") between 1 and 60',
            'booking_types_symbol_check' => '"symbol" in (\'work\', \'home\', \'external\', \'training\')',
            'booking_types_active_check' => '"is_active" in (0, 1)',
        ]);

        Schema::create('work_schedules', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $this->person($t);
            $t->date('valid_from');
            $t->date('valid_until')->nullable();
            $t->string('employment_group', 20);
            $t->integer('workload_basis_points');
            $t->string('job_title', 80)->nullable();
            $t->json('workdays');
            $t->integer('daily_target_minutes')->nullable();
            $t->boolean('is_off_in_school_holidays')->default(false);
            $t->string('source', 20);
            $t->uuid('staffing_release_id')->nullable();
            $this->audit($t);
            $t->index(['user_id', 'valid_from']);
        });
        StrictSchema::harden('work_schedules', [
            'work_schedules_period_check' => '"valid_until" is null or "valid_until" >= "valid_from"',
            'work_schedules_group_check' => '"employment_group" in (\'staff\', \'teacher\')',
            'work_schedules_workload_check' => '"workload_basis_points" between 1 and 10000',
            'work_schedules_target_check' => '"daily_target_minutes" is null or "daily_target_minutes" between 0 and 1440',
            'work_schedules_school_holidays_check' => '"is_off_in_school_holidays" in (0, 1)',
            'work_schedules_source_check' => '"source" in (\'manual\', \'staffing\')',
        ]);

        Schema::create('calendar_days', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $this->organization($t);
            $t->date('starts_on');
            $t->date('ends_on');
            $t->string('name', 80);
            $t->string('kind', 20);
            $t->integer('target_percent');
            $this->audit($t);
            $t->unique(['organization_id', 'starts_on', 'kind']);
            $t->index(['organization_id', 'ends_on']);
        });
        StrictSchema::harden('calendar_days', [
            'calendar_days_period_check' => '"ends_on" >= "starts_on"',
            'calendar_days_kind_check' => '"kind" in (\'public_holiday\', \'day_off\', \'school_holiday\')',
            'calendar_days_percent_check' => '"target_percent" between 0 and 100',
            'calendar_days_name_check' => 'length("name") between 1 and 80',
        ]);

        Schema::create('bookings', function (Blueprint $t) {
            $t->uuid('id')->primary();   // auf dem Gerät erzeugt (TIM-NF-01)
            $this->person($t);
            $t->foreignUuid('booking_type_id')->constrained()->restrictOnDelete();
            $t->foreignUuid('device_session_id')->nullable()->constrained()->nullOnDelete();
            $t->uuid('replaces_id')->nullable();
            $t->uuid('booking_correction_id')->nullable();
            $t->string('booking_kind', 20);
            $t->timestampTz('booked_at');
            $t->date('work_on');
            $t->string('origin', 20);
            $t->boolean('is_offline')->default(false);
            $t->integer('clock_offset_seconds')->default(0);
            $t->boolean('is_clock_deviant')->default(false);
            $t->timestampTz('received_at');
            $t->timestampTz('cancelled_at')->nullable();
            $t->string('cancel_reason', 20)->nullable();
            $this->audit($t);
            $t->index(['user_id', 'work_on']);
            $t->index(['user_id', 'booked_at']);
            $t->index('booking_type_id');
            $t->index('device_session_id');
            $t->index('replaces_id');
            $t->index('booking_correction_id');
        });
        StrictSchema::harden('bookings', [
            'bookings_kind_check' => '"booking_kind" in (\'clock_in\', \'break_start\', \'break_end\', \'clock_out\')',
            'bookings_origin_check' => '"origin" in (\'app\', \'web\', \'backdated\', \'correction\')',
            'bookings_offline_check' => '"is_offline" in (0, 1)',
            'bookings_deviant_check' => '"is_clock_deviant" in (0, 1)',
            'bookings_cancel_check' => '("cancelled_at" is null) = ("cancel_reason" is null)',
            'bookings_reason_check' => '"cancel_reason" is null or "cancel_reason" in (\'undone\', \'undone_offline\', \'corrected\')',
        ]);

        Schema::create('booking_corrections', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $this->person($t);
            $t->date('work_on');
            $t->json('proposed_bookings');
            $t->string('reason', 500);
            $t->string('status', 20);
            $this->decision($t);
            $this->audit($t);
            $t->index(['user_id', 'work_on']);
            $t->index(['organization_id', 'status']);
        });
        StrictSchema::harden('booking_corrections', [
            'booking_corrections_status_check' => '"status" in (\'requested\', \'confirmed\', \'rejected\', \'withdrawn\')',
            'booking_corrections_reason_check' => 'length("reason") between 3 and 500',
        ]);
    }

    public function down(): void
    {
        foreach (['booking_corrections', 'bookings', 'calendar_days', 'work_schedules', 'booking_types', 'working_time_rules'] as $table) {
            Schema::dropIfExists($table);
        }
    }

    private function organization(Blueprint $t): void
    {
        $t->foreignUuid('organization_id')->constrained()->restrictOnDelete();
    }

    private function person(Blueprint $t): void
    {
        $this->organization($t);
        $t->foreignUuid('user_id')->constrained()->restrictOnDelete();
        $t->index('organization_id');
    }

    private function decision(Blueprint $t): void
    {
        $t->uuid('decided_by_id')->nullable()->index();
        $t->timestampTz('decided_at')->nullable();
        $t->string('decision_note', 500)->nullable();
    }

    private function audit(Blueprint $t): void
    {
        $t->integer('lock_version')->default(1);
        $t->uuid('created_by_id')->nullable();
        $t->uuid('updated_by_id')->nullable();
        $t->timestampsTz();
    }
};
