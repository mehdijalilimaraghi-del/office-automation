<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('external_organizations', function (Blueprint $table): void {
            $table->foreignId('manager_contact_id')->nullable()->constrained('external_contacts')->noActionOnDelete();
            $table->string('organizational_title_prefix', 100)->nullable();
            $table->string('position', 255)->nullable();
            $table->string('personal_salutation', 100)->nullable();
            $table->string('professional_title', 100)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('external_organizations', function (Blueprint $table): void {
            $table->dropForeign(['manager_contact_id']);
            $table->dropColumn(['manager_contact_id', 'organizational_title_prefix', 'position', 'personal_salutation', 'professional_title']);
        });
    }
};
