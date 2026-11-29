<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('telephony_configuration_revisions', function (Blueprint $table): void {
            $table->id();
            $table->char('revision', 64)->unique();
            $table->longText('manifest');
            $table->timestamps();
        });
        Schema::create('telephony_unit_responsibilities', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('department_id')->unique()->constrained('departments')->cascadeOnDelete();
            // Membership and active status are checked live; do not constrain Core user deletion.
            $table->unsignedBigInteger('user_id')->index();
            $table->unsignedBigInteger('assigned_by');
            $table->timestamps();
        });
        Schema::create('telephony_call_records', function (Blueprint $table): void {
            $table->id();
            $table->uuid('external_id')->unique();
            $table->foreignId('device_id')->nullable()->constrained('telephony_devices')->nullOnDelete();
            $table->foreignId('configuration_revision_id')->constrained('telephony_configuration_revisions');
            $table->string('direction', 12);
            $table->string('result', 24);
            $table->string('source_extension', 6)->nullable();
            $table->string('target_extension', 6)->nullable();
            // Immutable identity snapshots retain history without changing Core deletion behavior.
            // Multiple cascading user/department FKs would also violate SQL Server cascade rules.
            foreach (['source_user_id', 'target_user_id', 'source_department_id', 'target_department_id'] as $owner) {
                $table->unsignedBigInteger($owner)->nullable()->index();
            }
            $table->string('caller_number', 32)->nullable();
            $table->string('dialed_number', 32)->nullable();
            $table->string('caller_name', 160)->nullable();
            $table->dateTime('started_at');
            $table->dateTime('ended_at');
            $table->unsignedInteger('duration_seconds');
            $table->unsignedInteger('connected_seconds')->default(0);
            $table->string('voicemail_path')->nullable();
            $table->char('voicemail_sha256', 64)->nullable();
            $table->unsignedSmallInteger('voicemail_seconds')->nullable();
            $table->char('payload_hash', 64);
            $table->timestamps();
            $table->index(['device_id', 'started_at']);
            $table->index('started_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('telephony_call_records');
        Schema::dropIfExists('telephony_unit_responsibilities');
        Schema::dropIfExists('telephony_configuration_revisions');
    }
};
