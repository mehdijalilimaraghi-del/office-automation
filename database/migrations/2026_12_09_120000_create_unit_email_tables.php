<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('unit_email_accounts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('department_id')->constrained('departments')->noActionOnDelete();
            $table->string('name', 150);
            $table->string('address', 254)->unique();
            $table->string('imap_host', 253);
            $table->unsignedSmallInteger('imap_port')->default(993);
            $table->string('imap_encryption', 8)->default('ssl');
            $table->string('imap_username', 254);
            $table->text('imap_password');
            $table->string('smtp_host', 253);
            $table->unsignedSmallInteger('smtp_port')->default(587);
            $table->string('smtp_encryption', 8)->default('tls');
            $table->string('smtp_username', 254)->nullable();
            $table->text('smtp_password')->nullable();
            $table->string('sent_folder', 255)->default('Sent');
            $table->string('trash_folder', 255)->default('Trash');
            $table->text('signature')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedBigInteger('last_inbox_uid')->nullable();
            $table->string('inbox_uidvalidity', 20)->nullable();
            $table->timestamp('last_polled_at')->nullable();
            $table->string('last_poll_error_code', 40)->nullable();
            $table->timestamps();
            $table->index(['department_id', 'is_active']);
        });
        Schema::create('unit_email_delegates', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('department_id')->constrained('departments')->noActionOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['department_id', 'user_id']);
        });
        Schema::create('unit_email_drafts', function (Blueprint $table): void {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->foreignId('account_id')->constrained('unit_email_accounts')->noActionOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('subject', 255)->default('');
            $table->text('recipients');
            $table->text('body');
            $table->string('in_reply_to', 510)->nullable();
            $table->string('message_id', 254)->unique();
            $table->string('status', 24)->default('draft');
            $table->unsignedInteger('revision')->default(1);
            $table->string('error_code', 40)->nullable();
            $table->boolean('sent_copy_saved')->default(false);
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
            $table->index(['account_id', 'status']);
        });
        Schema::create('unit_email_attachments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('draft_id')->constrained('unit_email_drafts')->noActionOnDelete();
            $table->string('name', 255);
            $table->string('path', 255);
            $table->string('mime', 150);
            $table->unsignedInteger('size');
            $table->timestamps();
        });
        Schema::create('unit_email_activities', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('account_id')->constrained('unit_email_accounts')->noActionOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 30);
            $table->string('reference', 64);
            $table->string('status', 20)->default('started');
            $table->timestamps();
            $table->index(['account_id', 'created_at']);
        });
    }

    public function down(): void
    {
        foreach (['unit_email_accounts', 'unit_email_drafts', 'unit_email_activities'] as $name) {
            if (DB::table($name)->exists()) {
                throw new RuntimeException('Email records exist; rollback requires review and backup.');
            }
        }
        foreach (['unit_email_activities', 'unit_email_attachments', 'unit_email_drafts', 'unit_email_delegates', 'unit_email_accounts'] as $name) {
            Schema::dropIfExists($name);
        }
    }
};
