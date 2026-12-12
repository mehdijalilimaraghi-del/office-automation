<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('planning_meetings', function (Blueprint $t) {
            $t->id();
            $t->foreignId('organizer_id')->constrained('users')->noActionOnDelete();
            $t->string('title', 255);
            $t->string('location', 500)->nullable();
            $t->dateTime('starts_at');
            $t->dateTime('ends_at');
            $t->string('status', 20)->default('draft');
            $t->unsignedInteger('revision')->default(1);
            $t->json('agenda');
            $t->unsignedSmallInteger('reminder_minutes')->default(15);
            $t->text('cancellation_reason')->nullable();
            $t->timestamps();
            $t->index(['status', 'starts_at']);
        });
        Schema::create('planning_participants', function (Blueprint $t) {
            $t->id();
            $t->foreignId('meeting_id')->constrained('planning_meetings')->noActionOnDelete();
            $t->foreignId('user_id')->constrained('users')->noActionOnDelete();
            $t->string('response', 20)->default('pending');
            $t->dateTime('responded_at')->nullable();
            $t->timestamps();
            $t->unique(['meeting_id', 'user_id']);
            $t->index(['user_id', 'response']);
        });
        Schema::create('planning_minutes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('meeting_id')->constrained('planning_meetings')->noActionOnDelete();
            $t->foreignId('writer_id')->constrained('users')->noActionOnDelete();
            $t->unsignedInteger('version');
            $t->text('content');
            $t->dateTime('published_at');
            $t->unique(['meeting_id', 'version']);
        });
        Schema::create('planning_task_links', function (Blueprint $t) {
            $t->id();
            $t->foreignId('meeting_id')->constrained('planning_meetings')->noActionOnDelete();
            $t->foreignId('task_id')->constrained('tasks')->noActionOnDelete();
            $t->foreignId('created_by')->constrained('users')->noActionOnDelete();
            $t->uuid('request_key');
            $t->timestamps();
            $t->unique(['meeting_id', 'task_id']);
            $t->unique(['meeting_id', 'request_key']);
        });
    }

    public function down(): void
    {
        foreach (['planning_meetings', 'planning_participants', 'planning_minutes', 'planning_task_links'] as $name) {
            if (Schema::hasTable($name) && DB::table($name)->exists()) {
                throw new RuntimeException('Populated planning records cannot be removed by rollback.');
            }
        }
        foreach (['planning_task_links', 'planning_minutes', 'planning_participants', 'planning_meetings'] as $name) {
            Schema::dropIfExists($name);
        }
    }
};
