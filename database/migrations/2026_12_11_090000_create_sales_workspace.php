<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales_settings', function (Blueprint $t) {
            $t->unsignedTinyInteger('id')->primary();
            $t->text('configuration');
            $t->unsignedInteger('revision')->default(1);
            $t->timestamps();
        });
        DB::table('sales_settings')->insert(['id' => 1, 'configuration' => json_encode(['department_id' => null, 'delegates' => [], 'currency' => 'IRR', 'pricing_mode' => 'manual', 'allow_price_override' => false, 'rounding' => 'half_up', 'approvals' => ['quotation' => [], 'invoice' => []]], JSON_THROW_ON_ERROR), 'revision' => 1, 'created_at' => now(), 'updated_at' => now()]);
        Schema::create('sales_customers', function (Blueprint $t) {
            $t->id();
            $t->foreignId('department_id')->constrained('departments')->noActionOnDelete();
            $t->foreignId('external_organization_id')->nullable()->constrained('external_organizations')->noActionOnDelete();
            $t->foreignId('external_contact_id')->nullable()->constrained('external_contacts')->noActionOnDelete();
            $t->foreignId('owner_id')->constrained('users')->noActionOnDelete();
            $t->string('name', 255);
            $t->string('national_id', 20)->nullable();
            $t->string('economic_code', 30)->nullable();
            $t->string('postal_code', 10)->nullable();
            $t->text('billing_address')->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
            $t->index(['department_id', 'is_active']);
        });
        DB::statement('CREATE UNIQUE INDEX sales_customer_organization_unique ON sales_customers(external_organization_id) WHERE external_organization_id IS NOT NULL');
        DB::statement('CREATE UNIQUE INDEX sales_customer_individual_unique ON sales_customers(external_contact_id) WHERE external_organization_id IS NULL AND external_contact_id IS NOT NULL');
        Schema::create('sales_catalog_items', function (Blueprint $t) {
            $t->id();
            $t->string('code', 60)->unique();
            $t->string('name', 255);
            $t->string('kind', 10);
            $t->string('unit', 40);
            $t->string('tax_service_id', 30)->nullable();
            $t->unsignedBigInteger('price_rial');
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });
        Schema::create('sales_opportunities', function (Blueprint $t) {
            $t->id();
            $t->foreignId('customer_id')->constrained('sales_customers')->noActionOnDelete();
            $t->foreignId('owner_id')->constrained('users')->noActionOnDelete();
            $t->string('title', 255);
            $t->string('stage', 30)->default('lead');
            $t->unsignedBigInteger('estimated_rial')->default(0);
            $t->text('outcome_note')->nullable();
            $t->date('expected_at')->nullable();
            $t->unsignedInteger('revision')->default(1);
            $t->timestamps();
            $t->index(['customer_id', 'stage']);
        });
        Schema::create('sales_documents', function (Blueprint $t) {
            $t->id();
            $t->foreignId('customer_id')->constrained('sales_customers')->noActionOnDelete();
            $t->foreignId('created_by')->constrained('users')->noActionOnDelete();
            $t->foreignId('source_id')->nullable()->constrained('sales_documents')->noActionOnDelete();
            $t->string('kind', 15);
            $t->string('subject', 255);
            $t->string('status', 20)->default('draft');
            $t->string('currency', 3);
            $t->string('rounding', 12);
            $t->text('customer_snapshot');
            $t->text('issuer_snapshot')->nullable();
            $t->text('lines');
            $t->text('terms')->nullable();
            $t->date('valid_until')->nullable();
            $t->unsignedBigInteger('subtotal_rial');
            $t->unsignedBigInteger('discount_rial');
            $t->unsignedBigInteger('tax_rial');
            $t->unsignedBigInteger('total_rial');
            $t->unsignedInteger('revision')->default(1);
            $t->text('approval_policy')->nullable();
            $t->unsignedTinyInteger('approval_step')->default(0);
            $t->unsignedInteger('approval_generation')->default(0);
            $t->foreignId('current_approver_id')->nullable()->constrained('users')->noActionOnDelete();
            $t->foreignId('approval_department_id')->nullable()->constrained('departments')->noActionOnDelete();
            $t->timestamp('submitted_at')->nullable();
            $t->timestamp('approved_at')->nullable();
            $t->timestamps();
            $t->index(['status', 'current_approver_id']);
            $t->index(['status', 'approval_department_id']);
        });
        Schema::create('sales_activities', function (Blueprint $t) {
            $t->id();
            $t->foreignId('customer_id')->constrained('sales_customers')->noActionOnDelete();
            $t->foreignId('created_by')->constrained('users')->noActionOnDelete();
            $t->foreignId('task_id')->nullable()->constrained('tasks')->noActionOnDelete();
            $t->string('kind', 20);
            $t->string('title', 255);
            $t->text('note')->nullable();
            $t->dateTime('next_at')->nullable();
            $t->timestamps();
        });
        Schema::create('sales_events', function (Blueprint $t) {
            $t->id();
            $t->foreignId('document_id')->constrained('sales_documents')->noActionOnDelete();
            $t->foreignId('actor_id')->constrained('users')->noActionOnDelete();
            $t->string('action', 30);
            $t->unsignedInteger('approval_generation')->default(0);
            $t->unsignedInteger('revision');
            $t->text('note')->nullable();
            $t->text('facts')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        if (DB::table('sales_settings')->where('revision', '>', 1)->exists()) {
            throw new RuntimeException('Commercial configuration exists; rollback requires review.');
        }
        foreach (['sales_customers', 'sales_catalog_items', 'sales_documents', 'sales_opportunities', 'sales_activities', 'sales_events'] as $name) {
            if (DB::table($name)->exists()) {
                throw new RuntimeException('Commercial records exist; rollback requires review and backup.');
            }
        }
        foreach (['sales_events', 'sales_activities', 'sales_documents', 'sales_opportunities', 'sales_catalog_items', 'sales_customers', 'sales_settings'] as $name) {
            Schema::dropIfExists($name);
        }
    }
};
