<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('telephony_fax_jobs', function (Blueprint $table): void {
            // Immutable audit linkage; no self-referential cascade on SQL Server.
            $table->unsignedBigInteger('retry_root_id')->nullable()->index();
            $table->unsignedTinyInteger('attempt_number')->default(1);
        });
    }

    public function down(): void
    {
        Schema::table('telephony_fax_jobs', function (Blueprint $table): void {
            $table->dropIndex(['retry_root_id']);
            $table->dropColumn(['retry_root_id', 'attempt_number']);
        });
    }
};
