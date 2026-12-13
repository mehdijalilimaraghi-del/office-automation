<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('integration_providers', function (Blueprint $t) {
            $t->id();
            $t->foreignId('owner_id')->constrained('users')->noActionOnDelete();
            $t->string('name', 150);
            $t->string('driver', 30);
            $t->json('configuration');
            $t->text('secrets');
            $t->boolean('is_active')->default(false);
            $t->boolean('supports_idempotency')->default(false);
            $t->unsignedInteger('revision')->default(1);
            $t->dateTime('last_tested_at')->nullable();
            $t->string('last_test_result', 80)->nullable();
            $t->timestamps();
            $t->index(['owner_id', 'is_active']);
        });
        Schema::create('integration_jobs', function (Blueprint $t) {
            $t->id();
            $t->uuid('public_id')->unique();
            $t->foreignId('provider_id')->constrained('integration_providers')->noActionOnDelete();
            $t->foreignId('owner_id')->constrained('users')->noActionOnDelete();
            $t->unsignedInteger('provider_revision');
            $t->string('idempotency_key', 64);
            $t->string('fingerprint', 64);
            $t->text('payload');
            $t->string('status', 20)->default('queued');
            $t->unsignedTinyInteger('attempts')->default(0);
            $t->dateTime('next_at');
            $t->uuid('lease_token')->nullable();
            $t->dateTime('lease_until')->nullable();
            $t->foreignId('email_draft_id')->nullable()->constrained('unit_email_drafts')->noActionOnDelete();
            $t->string('remote_reference', 255)->nullable();
            $t->string('error_code', 80)->nullable();
            $t->dateTime('finished_at')->nullable();
            $t->timestamps();
            $t->unique(['provider_id', 'idempotency_key']);
            $t->index(['status', 'next_at']);
        });
        Schema::create('identity_links', function (Blueprint $t) {
            $t->id();
            $t->foreignId('provider_id')->constrained('integration_providers')->noActionOnDelete();
            $t->foreignId('user_id')->constrained('users')->noActionOnDelete();
            $t->string('subject_hash', 64);
            $t->text('subject');
            $t->boolean('is_active')->default(true);
            $t->unsignedInteger('revision')->default(1);
            $t->timestamps();
            $t->unique(['provider_id', 'subject_hash']);
        });
    }

    public function down(): void
    {
        foreach (['identity_links', 'integration_jobs', 'integration_providers'] as $name) {
            if (Schema::hasTable($name) && DB::table($name)->exists()) {
                throw new RuntimeException('Populated integration data cannot be removed by rollback.');
            }
        }foreach (['identity_links', 'integration_jobs', 'integration_providers'] as $name) {
            Schema::dropIfExists($name);
        }
    }
};
