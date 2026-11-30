<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('telephony_fax_jobs', function (Blueprint $table): void {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->foreignId('device_id')->nullable()->constrained('telephony_devices')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('destination_number', 20);
            $table->string('subject', 150);
            $table->string('source_path');
            $table->string('source_kind', 8);
            $table->char('source_sha256', 64);
            $table->string('status', 20)->default('queued');
            $table->uuid('claim_key')->nullable();
            $table->uuid('attempt_id')->nullable();
            $table->char('prepared_sha256', 64)->nullable();
            $table->timestamp('claimed_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->foreignId('fax_id')->nullable()->constrained('telephony_faxes')->nullOnDelete();
            $table->timestamps();
            $table->index(['device_id', 'status', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('telephony_fax_jobs');
    }
};
