<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('telephony_fax_jobs', function (Blueprint $table): void {
            $table->string('destination_extension', 20)->nullable();
            $table->unsignedTinyInteger('extension_wait_seconds')->default(5);
        });
    }

    public function down(): void
    {
        if (\Illuminate\Support\Facades\DB::table('telephony_fax_jobs')->whereNotNull('destination_extension')->exists()) {
            throw new RuntimeException('Fax extension audit data exists; rollback requires review.');
        }
        Schema::table('telephony_fax_jobs', fn (Blueprint $table) => $table->dropColumn(['destination_extension', 'extension_wait_seconds']));
    }
};
