<?php

namespace Tests\Feature\Modules\Operations;

use App\Core\Departments\Models\Department;
use App\Models\User;
use App\Modules\Operations\Models\InventoryItem;
use App\Modules\Operations\Models\OperationsSetting;
use App\Modules\Operations\Models\Warehouse;
use App\Modules\Operations\Services\InventoryService;
use App\Modules\Operations\Services\RequestService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class InventoryTest extends TestCase
{
    use RefreshDatabase;

    private User $manager;

    private User $employee;

    private User $approver;

    private Department $unit;

    private Warehouse $first;

    private Warehouse $second;

    private InventoryItem $item;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->manager = User::factory()->create(['status' => 'active']);
        $this->employee = User::factory()->create(['status' => 'active']);
        $this->approver = User::factory()->create(['status' => 'active']);
        $this->unit = Department::create(['name' => 'Warehouse department', 'manager_id' => $this->manager->id, 'is_active' => true]);
        $this->employee->departments()->attach($this->unit->id);
        $s = OperationsSetting::find(1);
        $c = $s->configuration;
        $c['inventory'] = ['department_id' => $this->unit->id, 'delegates' => []];
        $c['approval_policies']['stock'] = [['type' => 'user', 'id' => $this->approver->id]];
        $s->update(['configuration' => $c]);
        $this->first = Warehouse::create(['code' => 'A', 'name' => 'Main', 'department_id' => $this->unit->id]);
        $this->second = Warehouse::create(['code' => 'B', 'name' => 'Second', 'department_id' => $this->unit->id]);
        $this->item = InventoryItem::create(['code' => 'ITEM', 'name' => 'Inventory fixture', 'unit' => 'piece']);
    }

    private function movement(string $kind, string $quantity = '3.125', array $extra = []): array
    {
        return array_replace(['kind' => $kind, 'request_key' => (string) Str::uuid(), 'warehouse_id' => $this->first->id, 'reason' => 'Synthetic receipt', 'items' => [['item_id' => $this->item->id, 'quantity' => $quantity]]], $extra);
    }

    public function test_fixed_point_receipts_transfer_and_reversal_are_exact_and_idempotent(): void
    {
        $service = app(InventoryService::class);
        $data = $this->movement('receipt');
        $id = $service->post($this->manager, $data);
        $this->assertSame($id, $service->post($this->manager, $data));
        $this->assertSame(3125, (int) DB::table('inventory_balances')->value('quantity_milli'));
        $transfer = $service->post($this->manager, $this->movement('transfer', '1.025', ['target_warehouse_id' => $this->second->id]));
        $this->assertSame(2100, (int) DB::table('inventory_balances')->where('warehouse_id', $this->first->id)->value('quantity_milli'));
        $this->assertSame(1025, (int) DB::table('inventory_balances')->where('warehouse_id', $this->second->id)->value('quantity_milli'));
        $service->post($this->manager, ['kind' => 'reversal', 'request_key' => (string) Str::uuid(), 'reversal_of' => $transfer, 'reason' => 'Return transfer']);
        $this->assertSame(3125, (int) DB::table('inventory_balances')->where('warehouse_id', $this->first->id)->value('quantity_milli'));
        $this->assertSame(0, (int) DB::table('inventory_balances')->where('warehouse_id', $this->second->id)->value('quantity_milli'));
        $this->assertSame(3, DB::table('inventory_movements')->count());
        $this->assertSame(5, DB::table('inventory_entries')->count());
    }

    public function test_negative_transfer_rolls_back_every_side_and_document(): void
    {
        $service = app(InventoryService::class);
        $service->post($this->manager, $this->movement('receipt', '1'));
        try {
            $service->post($this->manager, $this->movement('transfer', '2', ['target_warehouse_id' => $this->second->id]));
            $this->fail('Negative inventory accepted');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('items', $e->errors());
        }
        $this->assertSame(1, DB::table('inventory_movements')->count());
        $this->assertSame(1, DB::table('inventory_balances')->count());
        $this->assertSame(1000, (int) DB::table('inventory_balances')->value('quantity_milli'));
    }

    public function test_issue_requires_exact_approved_request_and_fulfills_once(): void
    {
        $s = app(InventoryService::class);
        $s->post($this->manager, $this->movement('receipt', '5'));
        $rs = app(RequestService::class);
        $r = $rs->save($this->employee, ['kind' => 'stock', 'title' => 'Stock request', 'department_id' => $this->unit->id, 'payload' => ['warehouse_id' => $this->first->id, 'items' => [['item_id' => $this->item->id, 'quantity' => '2']]]]);
        $rs->submit($this->employee, $r, 1);
        $rs->decide($this->approver, $r->fresh(), 2, 'approve', null);
        $issue = $this->movement('issue', '2', ['request_id' => $r->id]);
        $id = $s->post($this->manager, $issue);
        $this->assertSame($id, $s->post($this->manager, $issue));
        $this->assertSame('fulfilled', $r->fresh()->status);
        $this->assertSame(3000, (int) DB::table('inventory_balances')->value('quantity_milli'));
        $s->post($this->manager, ['kind' => 'reversal', 'request_key' => (string) Str::uuid(), 'reversal_of' => $id, 'reason' => 'Return of issue']);
        $this->assertSame('approved', $r->fresh()->status);
        $this->assertSame(5000, (int) DB::table('inventory_balances')->value('quantity_milli'));
    }

    public function test_unassigned_employee_cannot_read_stock_or_post_movement(): void
    {
        $this->actingAs($this->employee)->get(route('operations.inventory.index'))->assertForbidden();
        $this->post(route('operations.inventory.movements.store'), $this->movement('receipt'))->assertForbidden();
        $this->assertSame(0, DB::table('inventory_movements')->count());
    }

    public function test_idempotency_key_cannot_be_reused_with_different_quantity(): void
    {
        $s = app(InventoryService::class);
        $data = $this->movement('receipt');
        $s->post($this->manager, $data);
        $data['items'][0]['quantity'] = '4';
        try {
            $s->post($this->manager, $data);
            $this->fail('Conflicting receipt accepted');
        } catch (HttpException $e) {
            $this->assertSame(409, $e->getStatusCode());
        }
        $this->assertSame(3125, (int) DB::table('inventory_balances')->value('quantity_milli'));
    }
}
