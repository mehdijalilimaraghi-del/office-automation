<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payroll_settings', function (Blueprint $table) {
            $table->unsignedTinyInteger('workweek_days')->default(6);
            $table->unsignedSmallInteger('thursday_start')->nullable();
            $table->unsignedSmallInteger('thursday_end')->nullable();
            $table->unsignedSmallInteger('thursday_lunch')->nullable();
        });

        // Preserve the previous six-day schedule for existing installations.
        DB::table('payroll_settings')->update([
            'thursday_start' => DB::raw('shift_start'), 'thursday_end' => DB::raw('shift_end'),
            'thursday_lunch' => DB::raw('lunch_minutes'),
        ]);
    }

    public function down(): void
    {
        Schema::table('payroll_settings', function (Blueprint $table) {
            $table->dropColumn(['workweek_days', 'thursday_start', 'thursday_end', 'thursday_lunch']);
        });
    }
};
