<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('intelligence_settings', function (Blueprint $t) {
            $t->unsignedTinyInteger('id')->primary();
            $t->json('configuration');
            $t->unsignedInteger('revision')->default(1);
            $t->timestamps();
        });
        DB::table('intelligence_settings')->insert(['id' => 1, 'configuration' => json_encode(['pbx_crm_enabled' => false]), 'revision' => 1, 'created_at' => now(), 'updated_at' => now()]);
        Schema::create('automation_rules', function (Blueprint $t) {
            $t->id();
            $t->foreignId('owner_id')->constrained('users')->noActionOnDelete();
            $t->string('name', 150);
            $t->string('event_name', 60);
            $t->string('source_type', 30);
            $t->foreignId('department_id')->nullable()->constrained('departments')->noActionOnDelete();
            $t->string('action', 30);
            $t->dateTime('effective_at', 6)->default(DB::raw('SYSUTCDATETIME()'));
            $t->text('configuration');
            $t->boolean('is_active')->default(false);
            $t->unsignedInteger('revision')->default(1);
            $t->timestamps();
        });
        Schema::table('automation_rules', function (Blueprint $t) {
            $t->index(['owner_id', 'is_active']);
            $t->index(['event_name', 'source_type', 'is_active']);
        });
        Schema::create('automation_events', function (Blueprint $t) {
            $t->id();
            $t->uuid('event_key')->unique();
            $t->string('name', 60);
            $t->string('source_type', 30);
            $t->unsignedBigInteger('source_id');
            $t->foreignId('actor_id')->nullable()->constrained('users')->noActionOnDelete();
            $t->json('metadata');
            $t->unsignedTinyInteger('depth')->default(0);
            $t->dateTime('created_at', 6);
            $t->dateTime('processed_at')->nullable();
            $t->index(['processed_at', 'id']);
        });
        Schema::create('automation_runs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('rule_id')->constrained('automation_rules')->noActionOnDelete();
            $t->foreignId('event_id')->constrained('automation_events')->noActionOnDelete();
            $t->unsignedInteger('rule_revision');
            $t->text('snapshot');
            $t->string('status', 20)->default('pending');
            $t->unsignedTinyInteger('attempts')->default(0);
            $t->dateTime('next_at');
            $t->string('error_code', 80)->nullable();
            $t->string('output_type', 30)->nullable();
            $t->unsignedBigInteger('output_id')->nullable();
            $t->dateTime('finished_at')->nullable();
            $t->timestamps();
            $t->unique(['rule_id', 'event_id']);
            $t->index(['status', 'next_at']);
        });
        Schema::create('sla_policies', function (Blueprint $t) {
            $t->id();
            $t->foreignId('owner_id')->constrained('users')->noActionOnDelete();
            $t->string('name', 150);
            $t->string('source_type', 30);
            $t->json('statuses');
            $t->string('basis', 40);
            $t->unsignedInteger('duration_minutes');
            $t->unsignedInteger('escalation_minutes');
            $t->unsignedBigInteger('scan_after_id')->default(0);
            $t->string('warning_recipient', 30);
            $t->string('escalation_recipient', 30);
            $t->foreignId('department_id')->nullable()->constrained('departments')->noActionOnDelete();
            $t->boolean('is_active')->default(false);
            $t->unsignedInteger('revision')->default(1);
            $t->timestamps();
        });
        Schema::table('sla_policies', function (Blueprint $t) {
            $t->index(['owner_id', 'is_active']);
        });
        Schema::create('sla_cases', function (Blueprint $t) {
            $t->id();
            $t->foreignId('policy_id')->constrained('sla_policies')->noActionOnDelete();
            $t->unsignedInteger('policy_revision');
            $t->string('source_type', 30);
            $t->unsignedBigInteger('source_id');
            $t->string('fingerprint', 64);
            $t->dateTime('due_at');
            $t->string('status', 20)->default('open');
            $t->dateTime('warned_at')->nullable();
            $t->dateTime('escalated_at')->nullable();
            $t->string('error_code', 80)->nullable();
            $t->dateTime('checked_at');
            $t->timestamps();
            $t->unique(['policy_id', 'fingerprint']);
            $t->index(['status', 'due_at']);
        });
        Schema::create('crm_call_links', function (Blueprint $t) {
            $t->id();
            $t->foreignId('call_id')->unique()->constrained('telephony_call_records')->noActionOnDelete();
            $t->foreignId('customer_id')->nullable()->constrained('sales_customers')->noActionOnDelete();
            $t->string('match_status', 20);
            $t->foreignId('task_id')->nullable()->constrained('tasks')->noActionOnDelete();
            $t->foreignId('linked_by')->nullable()->constrained('users')->noActionOnDelete();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['automation_runs', 'automation_events', 'automation_rules', 'sla_cases', 'sla_policies', 'crm_call_links'] as $name) {
            if (Schema::hasTable($name) && DB::table($name)->exists()) {
                throw new RuntimeException('Populated intelligence data cannot be removed by rollback.');
            }
        }if (DB::table('intelligence_settings')->where('revision', '>', 1)->exists()) {
            throw new RuntimeException('Configured intelligence settings cannot be removed by rollback.');
        }foreach (['crm_call_links', 'sla_cases', 'sla_policies', 'automation_runs', 'automation_events', 'automation_rules', 'intelligence_settings'] as $name) {
            Schema::dropIfExists($name);
        }
    }
};
