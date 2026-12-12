<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('operations_task_links', function (Blueprint $t) {
            $t->id();
            $t->string('target_type', 30);
            $t->unsignedBigInteger('target_id');
            $t->foreignId('task_id')->constrained('tasks')->noActionOnDelete();
            $t->foreignId('linked_by')->constrained('users')->noActionOnDelete();
            $t->dateTime('created_at');
            $t->unique(['target_type', 'target_id', 'task_id'], 'operations_task_target_unique');
        });
    }

    public function down(): void
    {
        if (DB::table('operations_task_links')->exists()) {
            throw new RuntimeException('Populated operations task links cannot be removed by rollback.');
        }Schema::dropIfExists('operations_task_links');
    }
};
