<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('chat_channels', function (Blueprint $t) {
            $t->id();
            $t->string('kind', 20);
            $t->string('title', 150);
            $t->string('direct_key', 80)->nullable();
            $t->foreignId('department_id')->nullable()->constrained('departments')->noActionOnDelete();
            $t->foreignId('created_by')->constrained('users')->noActionOnDelete();
            $t->boolean('is_archived')->default(false);
            $t->unsignedInteger('revision')->default(1);
            $t->timestamps();
        });
        DB::statement('CREATE UNIQUE INDEX chat_channels_direct_unique ON chat_channels (direct_key) WHERE direct_key IS NOT NULL');
        Schema::create('chat_members', function (Blueprint $t) {
            $t->id();
            $t->foreignId('channel_id')->constrained('chat_channels')->noActionOnDelete();
            $t->foreignId('user_id')->constrained('users')->noActionOnDelete();
            $t->boolean('is_active')->default(true);
            $t->unsignedBigInteger('visible_after_id')->default(0);
            $t->unsignedBigInteger('last_read_id')->default(0);
            $t->timestamps();
            $t->unique(['channel_id', 'user_id']);
        });
        Schema::create('chat_member_events', function (Blueprint $t) {
            $t->id();
            $t->foreignId('channel_id')->constrained('chat_channels')->noActionOnDelete();
            $t->foreignId('user_id')->constrained('users')->noActionOnDelete();
            $t->foreignId('actor_id')->constrained('users')->noActionOnDelete();
            $t->string('action', 20);
            $t->unsignedBigInteger('visible_after_id');
            $t->dateTime('created_at');
        });
        Schema::create('chat_messages', function (Blueprint $t) {
            $t->id();
            $t->foreignId('channel_id')->constrained('chat_channels')->noActionOnDelete();
            $t->foreignId('sender_id')->constrained('users')->noActionOnDelete();
            $t->text('body');
            $t->string('reference_type', 20)->nullable();
            $t->unsignedBigInteger('reference_id')->nullable();
            $t->uuid('request_key')->unique();
            $t->string('fingerprint', 64);
            $t->dateTime('created_at');
            $t->index(['channel_id', 'id']);
        });
        Schema::create('chat_notices', function (Blueprint $t) {
            $t->id();
            $t->foreignId('message_id')->constrained('chat_messages')->noActionOnDelete();
            $t->foreignId('recipient_id')->constrained('users')->noActionOnDelete();
            $t->string('status', 20)->default('pending');
            $t->dateTime('created_at');
            $t->dateTime('sent_at')->nullable();
            $t->unique(['message_id', 'recipient_id']);
            $t->index(['status', 'id']);
        });
    }

    public function down(): void
    {
        foreach (['chat_notices', 'chat_messages', 'chat_member_events', 'chat_members', 'chat_channels'] as $name) {
            if (Schema::hasTable($name) && DB::table($name)->exists()) {
                throw new RuntimeException('Populated chat data cannot be removed by rollback.');
            }
        }foreach (['chat_notices', 'chat_messages', 'chat_member_events', 'chat_members', 'chat_channels'] as $name) {
            Schema::dropIfExists($name);
        }
    }
};
