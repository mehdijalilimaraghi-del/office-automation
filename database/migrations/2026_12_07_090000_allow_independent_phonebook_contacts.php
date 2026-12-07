<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $this->changeOrganizationNullability(true);
    }

    public function down(): void
    {
        if (DB::table('external_contacts')->whereNull('external_organization_id')->exists()) {
            throw new RuntimeException('Independent contacts exist; associate them with organizations before rolling back. No contacts were deleted.');
        }
        $this->changeOrganizationNullability(false);
    }

    private function changeOrganizationNullability(bool $nullable): void
    {
        Schema::table('external_contacts', fn (Blueprint $table) => $table->dropForeign(['external_organization_id']));
        Schema::table('external_contacts', fn (Blueprint $table) => $table->unsignedBigInteger('external_organization_id')->nullable($nullable)->change());
        Schema::table('external_contacts', fn (Blueprint $table) => $table->foreign('external_organization_id')->references('id')->on('external_organizations')->cascadeOnDelete());
    }
};
