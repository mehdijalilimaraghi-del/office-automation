<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales_documents', function (Blueprint $t) {
            $t->string('invoice_subject', 20)->default('original');
            $t->foreignId('reference_document_id')->nullable()->constrained('sales_documents')->noActionOnDelete();
            $t->foreignId('invoice_root_id')->nullable()->constrained('sales_documents')->noActionOnDelete();
            $t->index(['invoice_root_id', 'invoice_subject', 'status'], 'sales_invoice_reference_state');
        });
        Schema::table('sales_tax_dispatches', fn (Blueprint $t) => $t->dateTime('reference_accepted_at')->nullable());
    }

    public function down(): void
    {
        if (DB::table('sales_documents')->where('invoice_subject', '!=', 'original')->orWhereNotNull('reference_document_id')->orWhereNotNull('invoice_root_id')->exists()) {
            throw new RuntimeException('Refusing to remove referenced fiscal invoice history.');
        }
        if (DB::table('sales_tax_dispatches')->whereNotNull('reference_accepted_at')->exists()) {
            throw new RuntimeException('Refusing to remove reference acceptance history.');
        }
        Schema::table('sales_tax_dispatches', fn (Blueprint $t) => $t->dropColumn('reference_accepted_at'));
        Schema::table('sales_documents', function (Blueprint $t) {
            $t->dropIndex('sales_invoice_reference_state');
            $t->dropForeign(['reference_document_id']);
            $t->dropForeign(['invoice_root_id']);
            $t->dropColumn(['invoice_subject', 'reference_document_id', 'invoice_root_id']);
        });
    }
};
