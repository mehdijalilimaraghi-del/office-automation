<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payroll_settings', function (Blueprint $t) {
            $t->id();
            $t->foreignId('department_id')->nullable()->constrained()->noActionOnDelete();
            $t->text('delegates');
            $t->unsignedSmallInteger('shift_start')->nullable();
            $t->unsignedSmallInteger('shift_end')->nullable();
            $t->unsignedSmallInteger('lunch_minutes')->nullable();
            $t->unsignedInteger('revision')->default(1);
            $t->timestamps();
        });
        DB::table('payroll_settings')->insert(['delegates' => '[]', 'revision' => 1, 'created_at' => now(), 'updated_at' => now()]);
        Schema::create('payroll_legacy_rows', function (Blueprint $t) {
            $t->id();
            $t->string('source_table', 40);
            $t->string('source_id', 60);
            $t->bigInteger('legacy_employee_id')->nullable()->index();
            $t->longText('payload');
            $t->string('fingerprint', 64);
            $t->timestamps();
            $t->unique(['source_table', 'source_id']);
        });
        Schema::create('payroll_employee_links', function (Blueprint $t) {
            $t->id();
            $t->bigInteger('legacy_employee_id')->unique();
            $t->foreignId('user_id')->unique()->constrained()->noActionOnDelete();
            $t->foreignId('linked_by')->constrained('users')->noActionOnDelete();
            $t->timestamps();
        });
        Schema::create('payroll_entries', function (Blueprint $t) {
            $t->id();
            $t->string('record_key', 100)->unique();
            $t->foreignId('user_id')->constrained()->noActionOnDelete();
            $t->unsignedSmallInteger('year');
            $t->unsignedTinyInteger('month');
            $t->unsignedTinyInteger('day')->default(0);
            $t->string('kind', 24);
            $t->longText('payload');
            $t->unsignedInteger('revision')->default(1);
            $t->foreignId('updated_by')->nullable()->constrained('users')->noActionOnDelete();
            $t->timestamps();
            $t->index(['user_id', 'year', 'month', 'kind']);
        });
        Schema::create('payroll_payslips', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->noActionOnDelete();
            $t->unsignedSmallInteger('year');
            $t->unsignedTinyInteger('month');
            $t->longText('snapshot');
            $t->foreignId('published_by')->constrained('users')->noActionOnDelete();
            $t->timestamps();
            $t->unique(['user_id', 'year', 'month']);
        });
        Schema::create('payroll_tax_brackets', function (Blueprint $t) {
            $t->id();
            $t->unsignedSmallInteger('year');
            $t->unsignedSmallInteger('level');
            $t->bigInteger('lower_amount');
            $t->bigInteger('upper_amount')->nullable();
            $t->unsignedTinyInteger('percent');
            $t->bigInteger('previous_tax');
            $t->timestamps();
            $t->unique(['year', 'level']);
        });
        Schema::create('payroll_holidays', function (Blueprint $t) {
            $t->id();
            $t->unsignedSmallInteger('year');
            $t->unsignedTinyInteger('month');
            $t->unsignedTinyInteger('day');
            $t->boolean('is_active')->default(true);
            $t->timestamps();
            $t->unique(['year', 'month', 'day']);
        });
    }

    public function down(): void
    {
        foreach (['payroll_payslips', 'payroll_entries', 'payroll_employee_links', 'payroll_legacy_rows', 'payroll_tax_brackets', 'payroll_holidays'] as $table) {
            if (Schema::hasTable($table) && DB::table($table)->exists()) {
                throw new RuntimeException('Populated payroll data cannot be removed by rollback.');
            }
        }
        foreach (['payroll_payslips', 'payroll_entries', 'payroll_employee_links', 'payroll_legacy_rows', 'payroll_tax_brackets', 'payroll_holidays', 'payroll_settings'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
