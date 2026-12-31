<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('telegram_bots', function (Blueprint $table): void {
            $table->unsignedTinyInteger('id')->primary();
            $table->text('token');
            $table->text('transport_config')->nullable();
            $table->string('username', 100);
            $table->unsignedInteger('revision')->default(1);
            $table->boolean('enabled')->default(false);
            $table->unsignedBigInteger('update_offset')->default(0);
            $table->timestamp('last_poll_at')->nullable();
            $table->string('last_error', 40)->nullable();
            $table->timestamps();
        });
        Schema::create('telegram_links', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->text('chat_id');
            $table->string('chat_hash', 64)->unique();
            $table->unsignedInteger('bot_revision');
            $table->boolean('notifications')->default(false);
            $table->boolean('reminders')->default(false);
            $table->boolean('calls')->default(false);
            $table->boolean('previews')->default(false);
            $table->boolean('voice_files')->default(false);
            $table->timestamps();
        });
        Schema::create('telegram_pairing_codes', function (Blueprint $table): void {
            $table->foreignId('user_id')->primary()->constrained()->cascadeOnDelete();
            $table->string('code_hash', 64)->unique();
            $table->unsignedInteger('bot_revision');
            $table->timestamp('expires_at');
        });
        Schema::create('telegram_deliveries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('link_id');
            $table->uuid('notification_id')->unique();
            $table->string('status', 24)->default('pending');
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestamp('available_at');
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->string('error_code', 40)->nullable();
            $table->string('audio_status', 24)->nullable();
            $table->unsignedSmallInteger('audio_attempts')->default(0);
            $table->timestamp('audio_available_at')->nullable();
            $table->timestamp('audio_started_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'available_at']);
        });
        Schema::create('messenger_preferences', function (Blueprint $table): void {
            $table->foreignId('user_id')->primary()->constrained()->cascadeOnDelete();
            $table->string('mode', 24);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('messenger_preferences');
        Schema::dropIfExists('telegram_deliveries');
        Schema::dropIfExists('telegram_pairing_codes');
        Schema::dropIfExists('telegram_links');
        Schema::dropIfExists('telegram_bots');
    }
};
