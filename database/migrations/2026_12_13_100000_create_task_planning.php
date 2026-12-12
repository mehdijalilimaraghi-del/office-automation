<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('planning_controls', function (Blueprint $t) {
            $t->unsignedInteger('id')->primary();
        });
        DB::table('planning_controls')->insert(['id' => 1]);
        Schema::create('planning_subtasks', function (Blueprint $t) {
            $t->id();
            $t->foreignId('parent_id')->constrained('tasks')->noActionOnDelete();
            $t->foreignId('child_id')->constrained('tasks')->noActionOnDelete();
            $t->foreignId('created_by')->constrained('users')->noActionOnDelete();
            $t->timestamps();
            $t->unique('child_id');
            $t->index('parent_id');
        });
        Schema::create('planning_recurrences', function (Blueprint $t) {
            $t->id();
            $t->foreignId('owner_id')->constrained('users')->noActionOnDelete();
            $t->foreignId('template_task_id')->constrained('tasks')->noActionOnDelete();
            $t->uuid('request_key');
            $t->json('snapshot');
            $t->string('cadence', 12);
            $t->dateTime('next_at');
            $t->unsignedTinyInteger('anchor_day');
            $t->date('until_date')->nullable();
            $t->boolean('is_active')->default(true);
            $t->string('paused_reason', 40)->nullable();
            $t->unsignedInteger('revision')->default(1);
            $t->timestamps();
            $t->unique(['owner_id', 'request_key']);
            $t->index(['is_active', 'next_at']);
        });
        Schema::create('planning_occurrences', function (Blueprint $t) {
            $t->id();
            $t->foreignId('recurrence_id')->constrained('planning_recurrences')->noActionOnDelete();
            $t->foreignId('task_id')->constrained('tasks')->noActionOnDelete();
            $t->dateTime('occurrence_at');
            $t->dateTime('created_at');
            $t->unique(['recurrence_id', 'occurrence_at']);
        });
    }

    public function down(): void
    {
        foreach (['planning_subtasks', 'planning_recurrences', 'planning_occurrences'] as $name) {
            if (Schema::hasTable($name) && DB::table($name)->exists()) {
                throw new RuntimeException('Populated task planning data cannot be removed by rollback.');
            }
        }
        foreach (['planning_occurrences', 'planning_recurrences', 'planning_subtasks', 'planning_controls'] as $name) {
            Schema::dropIfExists($name);
        }
    }
};
