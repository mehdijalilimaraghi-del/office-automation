<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('telegram_pairing_codes', function (Blueprint $table): void {
            $table->text('mtproto_state')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('telegram_pairing_codes', function (Blueprint $table): void {
            $table->dropColumn('mtproto_state');
        });
    }
};
