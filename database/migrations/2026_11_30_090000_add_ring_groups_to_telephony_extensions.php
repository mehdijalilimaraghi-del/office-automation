<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('telephony_extensions', function (Blueprint $table): void {
            $table->string('ring_strategy', 16)->default('single');
            $table->text('ring_members')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('telephony_extensions', function (Blueprint $table): void {
            $table->dropColumn(['ring_strategy', 'ring_members']);
        });
    }
};
