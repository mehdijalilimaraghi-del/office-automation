<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('asset_categories', function (Blueprint $t) {
            $t->id();
            $t->string('name', 150);
            $t->boolean('is_active')->default(true);
            $t->unsignedInteger('revision')->default(1);
            $t->timestamps();
        });
        Schema::create('organization_assets', function (Blueprint $t) {
            $t->id();
            $t->string('code', 60)->unique();
            $t->string('name', 255);
            $t->foreignId('category_id')->constrained('asset_categories')->noActionOnDelete();
            $t->string('serial_number', 150)->nullable();
            $t->date('purchased_on')->nullable();
            $t->date('warranty_until')->nullable();
            $t->date('next_service_on')->nullable();
            $t->string('state', 20)->default('available');
            $t->foreignId('assigned_user_id')->nullable()->constrained('users')->noActionOnDelete();
            $t->foreignId('department_id')->nullable()->constrained('departments')->noActionOnDelete();
            $t->text('description')->nullable();
            $t->unsignedInteger('revision')->default(1);
            $t->timestamps();
            $t->index(['assigned_user_id', 'state']);
            $t->index(['next_service_on', 'state']);
        });
        Schema::create('asset_events', function (Blueprint $t) {
            $t->id();
            $t->foreignId('asset_id')->constrained('organization_assets')->noActionOnDelete();
            $t->foreignId('actor_id')->constrained('users')->noActionOnDelete();
            $t->foreignId('request_id')->nullable()->constrained('operations_requests')->noActionOnDelete();
            $t->uuid('request_key')->unique();
            $t->string('action', 30);
            $t->string('fingerprint', 64);
            $t->json('before');
            $t->json('after');
            $t->text('reason');
            $t->dateTime('created_at');
        });
    }

    public function down(): void
    {
        foreach (['asset_events', 'organization_assets', 'asset_categories'] as $name) {
            if (Schema::hasTable($name) && DB::table($name)->exists()) {
                throw new RuntimeException('Populated asset data cannot be removed by rollback.');
            }
        }foreach (['asset_events', 'organization_assets', 'asset_categories'] as $name) {
            Schema::dropIfExists($name);
        }
    }
};
