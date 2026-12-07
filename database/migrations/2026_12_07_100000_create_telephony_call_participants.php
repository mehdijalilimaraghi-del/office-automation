<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('telephony_call_participants', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('call_record_id')->constrained('telephony_call_records')->cascadeOnDelete();
            $table->string('extension', 6);
            $table->string('label', 160);
            $table->unsignedBigInteger('user_id')->nullable();
            $table->unsignedBigInteger('department_id')->nullable();
            $table->unique(['call_record_id', 'extension']);
            $table->index(['user_id', 'call_record_id']);
            $table->index(['department_id', 'call_record_id']);
        });
    }

    public function down(): void
    {
        if (DB::table('telephony_call_participants')->exists()) {
            throw new RuntimeException('Call participant history exists; no history was deleted. Review retention before rollback.');
        }
        Schema::dropIfExists('telephony_call_participants');
    }
};
