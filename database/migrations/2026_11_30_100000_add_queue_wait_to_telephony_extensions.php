<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('telephony_extensions', fn (Blueprint $table) => $table->unsignedSmallInteger('queue_wait_seconds')->default(120));
    }

    public function down(): void
    {
        Schema::table('telephony_extensions', fn (Blueprint $table) => $table->dropColumn('queue_wait_seconds'));
    }
};
