<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('telephony_devices', function (Blueprint $table): void {
            $table->unsignedSmallInteger('agent_protocol')->default(1);
        });
    }

    public function down(): void
    {
        Schema::table('telephony_devices', function (Blueprint $table): void {
            $table->dropColumn('agent_protocol');
        });
    }
};
