<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('telephony_faxes', function (Blueprint $table): void {
            $table->id();
            $table->uuid('external_id')->unique();
            $table->foreignId('device_id')->nullable()->constrained('telephony_devices')->nullOnDelete();
            $table->unsignedBigInteger('department_id')->index();
            $table->string('direction', 12);
            $table->boolean('success');
            $table->unsignedSmallInteger('result_code');
            $table->unsignedSmallInteger('pages')->default(0);
            $table->string('source_number', 32)->nullable();
            $table->string('destination_number', 32)->nullable();
            $table->dateTime('occurred_at')->index();
            $table->string('document_path')->nullable();
            $table->string('original_path')->nullable();
            $table->char('document_sha256', 64)->nullable();
            $table->char('original_sha256', 64)->nullable();
            $table->char('payload_hash', 64);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('telephony_faxes');
    }
};
