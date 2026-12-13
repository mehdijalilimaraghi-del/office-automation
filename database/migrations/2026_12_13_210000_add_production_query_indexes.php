<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private array $indexes = [['crm_call_links', 'crm_customer_call_lookup', ['customer_id', 'call_id']], ['telephony_call_records', 'call_source_time_lookup', ['source_user_id', 'started_at']], ['telephony_call_records', 'call_target_time_lookup', ['target_user_id', 'started_at']], ['telephony_extensions', 'extension_owner_lookup', ['owner_type', 'user_id', 'is_active']]];

    public function up(): void
    {
        foreach ($this->indexes as [$table,$name,$columns]) {
            if (Schema::hasTable($table) && ! Schema::hasIndex($table, $name)) {
                Schema::table($table, fn (Blueprint $t) => $t->index($columns, $name));
            }
        }
    }

    public function down(): void
    {
        foreach (array_reverse($this->indexes) as [$table,$name]) {
            if (Schema::hasTable($table) && Schema::hasIndex($table, $name)) {
                Schema::table($table, fn (Blueprint $t) => $t->dropIndex($name));
            }
        }
    }
};
