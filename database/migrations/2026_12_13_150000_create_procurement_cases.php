<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('procurement_cases', function (Blueprint $t) {
            $t->id();
            $t->foreignId('request_id')->unique()->constrained('operations_requests')->noActionOnDelete();
            $t->foreignId('created_by')->constrained('users')->noActionOnDelete();
            $t->string('title', 255);
            $t->text('description')->nullable();
            $t->date('due_on')->nullable();
            $t->string('status', 20)->default('open');
            $t->foreignId('order_request_id')->nullable()->constrained('operations_requests')->noActionOnDelete();
            $t->unsignedInteger('revision')->default(1);
            $t->timestamps();
        });
        Schema::create('procurement_quotes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('case_id')->constrained('procurement_cases')->noActionOnDelete();
            $t->foreignId('external_organization_id')->nullable()->constrained('external_organizations')->noActionOnDelete();
            $t->foreignId('external_contact_id')->nullable()->constrained('external_contacts')->noActionOnDelete();
            $t->text('supplier_snapshot');
            $t->string('reference', 100);
            $t->string('currency', 3);
            $t->json('lines');
            $t->bigInteger('total_rial');
            $t->date('valid_until');
            $t->unsignedSmallInteger('delivery_days');
            $t->text('terms')->nullable();
            $t->foreignId('recorded_by')->constrained('users')->noActionOnDelete();
            $t->unsignedInteger('revision')->default(1);
            $t->timestamps();
            $t->index(['case_id', 'id']);
        });
    }

    public function down(): void
    {
        foreach (['procurement_quotes', 'procurement_cases'] as $name) {
            if (Schema::hasTable($name) && DB::table($name)->exists()) {
                throw new RuntimeException('Populated procurement data cannot be removed by rollback.');
            }
        }Schema::dropIfExists('procurement_quotes');
        Schema::dropIfExists('procurement_cases');
    }
};
