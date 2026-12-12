<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('operations_settings', function (Blueprint $t) {
            $t->unsignedInteger('id')->primary();
            $t->json('configuration');
            $t->unsignedInteger('revision')->default(1);
            $t->timestamps();
        });
        DB::table('operations_settings')->insert(['id' => 1, 'configuration' => json_encode(['hr' => ['department_id' => null, 'delegates' => []], 'procurement' => ['department_id' => null, 'delegates' => []], 'inventory' => ['department_id' => null, 'delegates' => []], 'assets' => ['department_id' => null, 'delegates' => []], 'approval_policies' => []]), 'revision' => 1, 'created_at' => now(), 'updated_at' => now()]);
        Schema::create('operations_requests', function (Blueprint $t) {
            $t->id();
            $t->foreignId('requester_id')->constrained('users')->noActionOnDelete();
            $t->foreignId('department_id')->constrained('departments')->noActionOnDelete();
            $t->string('kind', 30);
            $t->string('title', 255);
            $t->text('payload');
            $t->string('status', 20)->default('draft');
            $t->unsignedInteger('revision')->default(1);
            $t->unsignedInteger('generation')->default(0);
            $t->json('approval_policy')->nullable();
            $t->unsignedTinyInteger('approval_step')->default(0);
            $t->foreignId('current_approver_id')->nullable()->constrained('users')->noActionOnDelete();
            $t->foreignId('approval_department_id')->nullable()->constrained('departments')->noActionOnDelete();
            $t->dateTime('submitted_at')->nullable();
            $t->dateTime('approved_at')->nullable();
            $t->dateTime('fulfilled_at')->nullable();
            $t->timestamps();
            $t->index(['status', 'current_approver_id']);
            $t->index(['kind', 'requester_id']);
        });
        Schema::create('operations_request_events', function (Blueprint $t) {
            $t->id();
            $t->foreignId('request_id')->constrained('operations_requests')->noActionOnDelete();
            $t->foreignId('actor_id')->nullable()->constrained('users')->noActionOnDelete();
            $t->unsignedInteger('generation');
            $t->string('action', 30);
            $t->text('note')->nullable();
            $t->dateTime('created_at');
            $t->index(['request_id', 'generation']);
        });
        Schema::create('operations_notices', function (Blueprint $t) {
            $t->id();
            $t->foreignId('request_id')->constrained('operations_requests')->noActionOnDelete();
            $t->foreignId('recipient_id')->constrained('users')->noActionOnDelete();
            $t->string('delivery_key', 64)->unique();
            $t->text('payload');
            $t->string('status', 20)->default('pending');
            $t->dateTime('created_at');
            $t->dateTime('sent_at')->nullable();
            $t->index(['status', 'id']);
        });
    }

    public function down(): void
    {
        foreach (['operations_requests', 'operations_request_events', 'operations_notices'] as $name) {
            if (Schema::hasTable($name) && DB::table($name)->exists()) {
                throw new RuntimeException('Populated operations requests cannot be rolled back.');
            }
        }
        if (Schema::hasTable('operations_settings') && (int) DB::table('operations_settings')->value('revision') > 1) {
            throw new RuntimeException('Configured operations settings cannot be removed by rollback.');
        }
        foreach (['operations_notices', 'operations_request_events', 'operations_requests', 'operations_settings'] as $name) {
            Schema::dropIfExists($name);
        }
    }
};
