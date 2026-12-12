<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales_documents', fn (Blueprint $t) => $t->text('tax_configuration')->nullable());
        Schema::table('sales_catalog_items', fn (Blueprint $t) => $t->string('tax_unit_code', 8)->nullable());
        Schema::create('sales_tax_sequences', function (Blueprint $t) {
            $t->string('memory_id', 6)->primary();
            $t->unsignedBigInteger('next_serial');
            $t->timestamps();
        });
        Schema::create('sales_tax_dispatches', function (Blueprint $t) {
            $t->id();
            $t->foreignId('document_id')->constrained('sales_documents')->noActionOnDelete();
            $t->unique('document_id');
            $t->foreignId('created_by')->constrained('users')->noActionOnDelete();
            $t->unsignedInteger('document_revision');
            $t->string('memory_id', 6);
            $t->unsignedBigInteger('serial');
            $t->unique(['memory_id', 'serial']);
            $t->string('request_uid', 36)->unique();
            $t->string('tax_id', 22)->unique();
            $t->text('payload');
            $t->string('payload_hash', 64);
            $t->string('status', 32)->default('prepared');
            $t->string('reference_number', 100)->nullable();
            $t->string('buyer_status', 40)->nullable();
            $t->text('receipt')->nullable();
            $t->text('buyer_receipt')->nullable();
            $t->string('error_code', 64)->nullable();
            $t->unsignedInteger('attempts')->default(0);
            $t->unsignedInteger('inquiry_attempts')->default(0);
            $t->dateTime('issued_at');
            $t->dateTime('sent_at')->nullable();
            $t->dateTime('last_inquired_at')->nullable();
            $t->dateTime('next_inquiry_at')->nullable()->index();
            $t->dateTime('inquiry_locked_until')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        if (DB::table('sales_tax_dispatches')->exists() || DB::table('sales_tax_sequences')->exists() || DB::table('sales_documents')->whereNotNull('tax_configuration')->exists() || DB::table('sales_catalog_items')->whereNotNull('tax_unit_code')->exists()) {
            throw new RuntimeException('Refusing to remove fiscal numbering or tax submission history.');
        }
        Schema::dropIfExists('sales_tax_dispatches');
        Schema::dropIfExists('sales_tax_sequences');
        Schema::table('sales_documents', fn (Blueprint $t) => $t->dropColumn('tax_configuration'));
        Schema::table('sales_catalog_items', fn (Blueprint $t) => $t->dropColumn('tax_unit_code'));
    }
};
