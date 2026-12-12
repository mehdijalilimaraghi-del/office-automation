<?php

namespace Tests\Feature\Modules\Operations;

use App\Core\Departments\Models\Department;
use App\Models\User;
use App\Modules\Operations\Models\AssetCategory;
use App\Modules\Operations\Models\BusinessRequest;
use App\Modules\Operations\Models\ChatChannel;
use App\Modules\Operations\Models\InventoryItem;
use App\Modules\Operations\Models\LeavePolicy;
use App\Modules\Operations\Models\OperationsSetting;
use App\Modules\Operations\Models\ProcurementCase;
use App\Modules\Tasks\Models\Task;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class MigrationSafetyTest extends TestCase
{
    use RefreshDatabase;

    public function test_populated_domain_migrations_refuse_rollback_before_dropping_tables(): void
    {
        $user = User::factory()->create(['status' => 'active']);
        OperationsSetting::find(1)->update(['revision' => 2]);
        LeavePolicy::create(['name' => 'Configured leave', 'deducts_balance' => true, 'day_minutes' => 480, 'is_active' => true]);
        InventoryItem::create(['code' => 'PROTECTED', 'name' => 'Protected item', 'unit' => 'piece']);
        AssetCategory::create(['name' => 'Protected assets']);
        ChatChannel::create(['kind' => 'group', 'title' => 'Protected group', 'created_by' => $user->id]);
        $department = Department::create(['name' => 'Protected unit', 'manager_id' => $user->id, 'is_active' => true]);
        $request = BusinessRequest::create(['requester_id' => $user->id, 'department_id' => $department->id, 'kind' => 'purchase', 'title' => 'Protected request', 'payload' => ['description' => 'Synthetic']]);
        ProcurementCase::create(['request_id' => $request->id, 'created_by' => $user->id, 'title' => 'Protected procurement']);
        $task = Task::create(['title' => 'Protected follow-up', 'created_by' => $user->id, 'assignee_id' => $user->id, 'status' => 'todo', 'priority' => 'normal', 'review_required' => true, 'review_status' => 'not_started', 'is_active' => true]);
        DB::table('operations_task_links')->insert(['target_type' => 'procurement', 'target_id' => 1, 'task_id' => $task->id, 'linked_by' => $user->id, 'created_at' => now()]);
        foreach (['2026_12_13_120000_create_operations_requests.php' => 'operations_settings', '2026_12_13_130000_create_hr_records.php' => 'hr_leave_policies', '2026_12_13_140000_create_inventory_ledger.php' => 'inventory_items', '2026_12_13_150000_create_procurement_cases.php' => 'procurement_cases', '2026_12_13_180000_create_operations_task_links.php' => 'operations_task_links', '2026_12_13_160000_create_organization_assets.php' => 'asset_categories', '2026_12_13_170000_create_internal_chat.php' => 'chat_channels'] as $name => $table) {
            $migration = require database_path('migrations/'.$name);
            try {
                $migration->down();
                $this->fail('Populated rollback accepted: '.$name);
            } catch (\RuntimeException $e) {
                $this->assertNotEmpty($e->getMessage());
            }$this->assertTrue(Schema::hasTable($table));
            $this->assertDatabaseCount($table, 1);
        }
    }
}
