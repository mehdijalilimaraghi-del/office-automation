<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_warehouses', function (Blueprint $t) {
            $t->id();
            $t->string('code', 40)->unique();
            $t->string('name', 150);
            $t->foreignId('department_id')->constrained('departments')->noActionOnDelete();
            $t->boolean('is_active')->default(true);
            $t->unsignedInteger('revision')->default(1);
            $t->timestamps();
        });
        Schema::create('inventory_items', function (Blueprint $t) {
            $t->id();
            $t->string('code', 60)->unique();
            $t->string('name', 255);
            $t->string('unit', 40);
            $t->unsignedBigInteger('minimum_milli')->default(0);
            $t->boolean('is_active')->default(true);
            $t->unsignedInteger('revision')->default(1);
            $t->timestamps();
        });
        Schema::create('inventory_balances', function (Blueprint $t) {
            $t->id();
            $t->foreignId('warehouse_id')->constrained('inventory_warehouses')->noActionOnDelete();
            $t->foreignId('item_id')->constrained('inventory_items')->noActionOnDelete();
            $t->bigInteger('quantity_milli')->default(0);
            $t->timestamps();
            $t->unique(['warehouse_id', 'item_id']);
        });
        Schema::create('inventory_movements', function (Blueprint $t) {
            $t->id();
            $t->uuid('request_key')->unique();
            $t->foreignId('actor_id')->constrained('users')->noActionOnDelete();
            $t->foreignId('request_id')->nullable()->constrained('operations_requests')->noActionOnDelete();
            $t->foreignId('recipient_id')->nullable()->constrained('users')->noActionOnDelete();
            $t->string('kind', 30);
            $t->text('reason');
            $t->string('fingerprint', 64);
            $t->foreignId('reversal_of')->nullable()->constrained('inventory_movements')->noActionOnDelete();
            $t->dateTime('created_at');
        });
        DB::statement('CREATE UNIQUE INDEX inventory_movements_reversal_unique ON inventory_movements (reversal_of) WHERE reversal_of IS NOT NULL');
        Schema::create('inventory_entries', function (Blueprint $t) {
            $t->id();
            $t->foreignId('movement_id')->constrained('inventory_movements')->noActionOnDelete();
            $t->foreignId('balance_id')->constrained('inventory_balances')->noActionOnDelete();
            $t->bigInteger('delta_milli');
            $t->bigInteger('balance_after_milli');
            $t->dateTime('created_at');
            $t->index(['balance_id', 'id']);
        });
    }

    public function down(): void
    {
        foreach (['inventory_entries', 'inventory_movements', 'inventory_balances', 'inventory_items', 'inventory_warehouses'] as $name) {
            if (Schema::hasTable($name) && DB::table($name)->exists()) {
                throw new RuntimeException('Populated inventory data cannot be removed by rollback.');
            }
        }foreach (['inventory_entries', 'inventory_movements', 'inventory_balances', 'inventory_items', 'inventory_warehouses'] as $name) {
            Schema::dropIfExists($name);
        }
    }
};
