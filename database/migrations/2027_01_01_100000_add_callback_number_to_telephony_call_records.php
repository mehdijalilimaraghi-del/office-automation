<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('telephony_call_records', fn (Blueprint $table) => $table->string('callback_number', 11)->nullable());
    }

    public function down(): void
    {
        Schema::table('telephony_call_records', fn (Blueprint $table) => $table->dropColumn('callback_number'));
    }
};
