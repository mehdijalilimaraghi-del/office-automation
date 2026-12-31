<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('telephony_call_followers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('call_record_id')->constrained('telephony_call_records')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users');
            $table->boolean('responsible');
            $table->unique(['call_record_id', 'user_id']);
            $table->index(['user_id', 'call_record_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('telephony_call_followers');
    }
};
