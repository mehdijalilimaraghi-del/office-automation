<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales_tax_profiles', function (Blueprint $t) {
            $t->unsignedTinyInteger('id')->primary();
            $t->unsignedInteger('revision')->default(1);
            $t->string('memory_id', 6)->nullable();
            $t->string('signer_mode', 24)->default('uploaded_key');
            $t->string('certificate_thumbprint', 64)->nullable();
            $t->text('certificate_metadata')->nullable();
            $t->text('certificate_pem')->nullable();
            $t->text('private_key')->nullable();
            $t->text('key_password')->nullable();
            $t->text('sender_ids');
            $t->text('inquirer_ids');
            $t->timestamps();
        });
        DB::table('sales_tax_profiles')->insert(['id' => 1, 'revision' => 1, 'signer_mode' => 'uploaded_key', 'sender_ids' => '[]', 'inquirer_ids' => '[]', 'created_at' => now(), 'updated_at' => now()]);
    }

    public function down(): void
    {
        if (DB::table('sales_tax_profiles')->where('revision', '>', 1)->orWhereNotNull('memory_id')->orWhereNotNull('private_key')->exists()) {
            throw new RuntimeException('Refusing to remove configured tax credentials. Review backup and data retention first.');
        }
        Schema::dropIfExists('sales_tax_profiles');
    }
};
