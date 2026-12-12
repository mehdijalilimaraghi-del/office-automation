<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hr_employee_records', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->unique()->constrained('users')->noActionOnDelete();
            $t->string('personnel_code', 50)->unique();
            $t->string('employment_type', 30);
            $t->string('employment_status', 20);
            $t->date('started_on')->nullable();
            $t->date('contract_ends_on')->nullable();
            $t->text('private_data');
            $t->unsignedInteger('revision')->default(1);
            $t->timestamps();
        });
        Schema::create('hr_employee_history', function (Blueprint $t) {
            $t->id();
            $t->foreignId('record_id')->constrained('hr_employee_records')->noActionOnDelete();
            $t->foreignId('actor_id')->constrained('users')->noActionOnDelete();
            $t->unsignedInteger('revision');
            $t->text('snapshot');
            $t->dateTime('created_at');
            $t->unique(['record_id', 'revision']);
        });
        Schema::create('hr_leave_policies', function (Blueprint $t) {
            $t->id();
            $t->string('name', 150);
            $t->boolean('deducts_balance')->default(true);
            $t->unsignedSmallInteger('day_minutes')->default(480);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });
        Schema::create('hr_leave_accounts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained('users')->noActionOnDelete();
            $t->foreignId('policy_id')->constrained('hr_leave_policies')->noActionOnDelete();
            $t->integer('balance_minutes')->default(0);
            $t->unsignedInteger('reserved_minutes')->default(0);
            $t->timestamps();
            $t->unique(['user_id', 'policy_id']);
        });
        Schema::create('hr_leave_entries', function (Blueprint $t) {
            $t->id();
            $t->foreignId('account_id')->constrained('hr_leave_accounts')->noActionOnDelete();
            $t->foreignId('request_id')->nullable()->constrained('operations_requests')->noActionOnDelete();
            $t->foreignId('actor_id')->constrained('users')->noActionOnDelete();
            $t->integer('delta_minutes');
            $t->string('kind', 30);
            $t->uuid('request_key')->unique();
            $t->text('reason');
            $t->dateTime('created_at');
        });
        Schema::create('hr_leave_reservations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('request_id')->constrained('operations_requests')->noActionOnDelete();
            $t->unsignedInteger('generation');
            $t->foreignId('account_id')->constrained('hr_leave_accounts')->noActionOnDelete();
            $t->unsignedInteger('minutes');
            $t->dateTime('starts_at');
            $t->dateTime('ends_at');
            $t->string('status', 20);
            $t->timestamps();
            $t->unique(['request_id', 'generation']);
        });
        Schema::create('hr_attendance', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained('users')->noActionOnDelete();
            $t->foreignId('actor_id')->constrained('users')->noActionOnDelete();
            $t->dateTime('checked_in_at');
            $t->dateTime('checked_out_at')->nullable();
            $t->string('source', 20);
            $t->uuid('request_key')->unique();
            $t->text('correction_reason')->nullable();
            $t->unsignedInteger('revision')->default(1);
            $t->timestamps();
            $t->index(['user_id', 'checked_in_at']);
        });
        Schema::create('hr_attendance_receipts', function (Blueprint $t) {
            $t->uuid('request_key')->primary();
            $t->foreignId('attendance_id')->constrained('hr_attendance')->noActionOnDelete();
            $t->foreignId('actor_id')->constrained('users')->noActionOnDelete();
            $t->string('kind', 20);
            $t->dateTime('created_at');
        });
    }

    public function down(): void
    {
        foreach (['hr_employee_history', 'hr_employee_records', 'hr_leave_policies', 'hr_leave_accounts', 'hr_leave_entries', 'hr_leave_reservations', 'hr_attendance', 'hr_attendance_receipts'] as $name) {
            if (Schema::hasTable($name) && DB::table($name)->exists()) {
                throw new RuntimeException('Populated HR data cannot be removed by rollback.');
            }
        }
        foreach (['hr_employee_history', 'hr_attendance_receipts', 'hr_attendance', 'hr_leave_reservations', 'hr_leave_entries', 'hr_leave_accounts', 'hr_leave_policies', 'hr_employee_records'] as $name) {
            Schema::dropIfExists($name);
        }
    }
};
