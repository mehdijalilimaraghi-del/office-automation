<?php

namespace App\Modules\Operations\Http\Controllers;

use App\Core\Audit\Services\AuditService;
use App\Core\Departments\Models\Department;
use App\Http\Controllers\Controller;
use App\Modules\Operations\Models\BusinessRequest;
use App\Modules\Operations\Models\InventoryItem;
use App\Modules\Operations\Models\InventoryMovement;
use App\Modules\Operations\Models\OperationsSetting;
use App\Modules\Operations\Models\Warehouse;
use App\Modules\Operations\Services\InventoryService;
use App\Modules\Operations\Services\OperationsAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

final class InventoryController extends Controller
{
    private function guard(Request $r, bool $manager = false): void
    {
        app(OperationsController::class)->guard($r);
        abort_unless($manager ? app(OperationsAccess::class)->manager($r->user(), 'inventory') : app(OperationsAccess::class)->staff($r->user(), 'inventory'), 403);
    }

    public function index(Request $r)
    {
        $this->guard($r);
        $v = $r->validate(['warehouse_id' => 'nullable|integer|exists:inventory_warehouses,id', 'q' => 'nullable|string|max:150', 'low' => 'nullable|boolean']);
        $balances = DB::table('inventory_balances as balance')->join('inventory_items as item', 'item.id', '=', 'balance.item_id')->join('inventory_warehouses as warehouse', 'warehouse.id', '=', 'balance.warehouse_id')->when($v['warehouse_id'] ?? null, fn ($q, $id) => $q->where('warehouse.id', $id))->when($v['q'] ?? null, fn ($q, $term) => $q->where('item.name', 'like', '%'.str_replace(['[', '%', '_'], ['[[]', '[%]', '[_]'], $term).'%'))->when($v['low'] ?? false, fn ($q) => $q->whereColumn('balance.quantity_milli', '<=', 'item.minimum_milli'))->orderBy('warehouse.name')->orderBy('item.name')->paginate(30, ['balance.id', 'balance.quantity_milli', 'item.name as item_name', 'item.code', 'item.unit', 'item.minimum_milli', 'warehouse.name as warehouse_name'])->withQueryString();

        return Inertia::render('Operations/Inventory/Index', ['balances' => $balances, 'warehouses' => Warehouse::orderBy('name')->get(), 'filters' => $v, 'canManage' => app(OperationsAccess::class)->manager($r->user(), 'inventory')]);
    }

    public function masters(Request $r)
    {
        $this->guard($r);

        return Inertia::render('Operations/Inventory/Masters', ['warehouses' => Warehouse::with('department:id,name')->orderBy('name')->get(), 'items' => InventoryItem::orderBy('name')->paginate(30)->withQueryString(), 'departments' => Department::where('is_active', true)->get(['id', 'name']), 'canManage' => app(OperationsAccess::class)->manager($r->user(), 'inventory')]);
    }

    public function saveWarehouse(Request $r, ?Warehouse $warehouse = null)
    {
        $this->guard($r, true);
        $v = $r->validate(['revision' => ($warehouse ? 'required' : 'nullable').'|integer|min:1', 'code' => 'required|string|max:40', 'name' => 'required|string|max:150', 'department_id' => 'required|integer|exists:departments,id', 'is_active' => 'required|boolean']);
        DB::transaction(function () use ($r, $v, $warehouse) {
            OperationsSetting::whereKey(1)->lockForUpdate()->firstOrFail();
            $this->guard($r, true);
            $row = $warehouse ? Warehouse::whereKey($warehouse->id)->lockForUpdate()->firstOrFail() : new Warehouse;
            abort_if($row->exists && $row->revision !== (int) $v['revision'], 409);
            abort_unless(Department::whereKey($v['department_id'])->where('is_active', true)->exists(), 422);
            if (Warehouse::where('code', $v['code'])->when($row->exists, fn ($q) => $q->where('id', '!=', $row->id))->exists()) {
                throw ValidationException::withMessages(['code' => 'کد انبار تکراری است.']);
            }
            $row->fill(collect($v)->except('revision')->all());
            if ($row->exists) {
                $row->revision++;
            }
            $row->save();
            app(AuditService::class)->record('inventory.warehouse.saved', $row);
        });

        return back()->with('success', 'انبار ذخیره شد.');
    }

    public function saveItem(Request $r, ?InventoryItem $item = null)
    {
        $this->guard($r, true);
        $v = $r->validate(['revision' => ($item ? 'required' : 'nullable').'|integer|min:1', 'code' => 'required|string|max:60', 'name' => 'required|string|max:255', 'unit' => 'required|string|max:40', 'minimum' => 'required|string|max:20', 'is_active' => 'required|boolean']);
        DB::transaction(function () use ($r, $v, $item) {
            OperationsSetting::whereKey(1)->lockForUpdate()->firstOrFail();
            $this->guard($r, true);
            $row = $item ? InventoryItem::whereKey($item->id)->lockForUpdate()->firstOrFail() : new InventoryItem;
            abort_if($row->exists && $row->revision !== (int) $v['revision'], 409);
            if (InventoryItem::where('code', $v['code'])->when($row->exists, fn ($q) => $q->where('id', '!=', $row->id))->exists()) {
                throw ValidationException::withMessages(['code' => 'کد کالا تکراری است.']);
            }
            if ($row->exists && $row->unit !== $v['unit'] && DB::table('inventory_balances')->where('item_id', $row->id)->exists()) {
                throw ValidationException::withMessages(['unit' => 'واحد کالای دارای گردش قابل تغییر نیست؛ کالای جدید تعریف کنید.']);
            }
            $row->fill(collect($v)->except(['revision', 'minimum'])->all());
            $row->minimum_milli = $v['minimum'] === '0' ? 0 : app(InventoryService::class)->quantity($v['minimum']);
            if ($row->exists) {
                $row->revision++;
            }
            $row->save();
            app(AuditService::class)->record('inventory.item.saved', $row);
        });

        return back()->with('success', 'کالا ذخیره شد.');
    }

    public function movements(Request $r)
    {
        $this->guard($r);

        return Inertia::render('Operations/Inventory/Movements', ['movements' => InventoryMovement::with(['actor:id,name', 'entries.balance.item:id,name,unit', 'entries.balance.warehouse:id,name'])->latest('id')->paginate(25)->withQueryString(), 'warehouses' => Warehouse::where('is_active', true)->get(['id', 'name']), 'items' => InventoryItem::where('is_active', true)->get(['id', 'name', 'code', 'unit']), 'approved' => BusinessRequest::where('kind', 'stock')->where('status', 'approved')->with('requester:id,name')->latest('id')->limit(100)->get()->map(fn ($row) => ['id' => $row->id, 'title' => $row->title, 'requester' => $row->requester?->name, 'payload' => $row->payload])]);
    }

    public function post(Request $r, InventoryService $service)
    {
        $this->guard($r);
        $v = $r->validate(['request_key' => 'required|uuid', 'kind' => 'required|in:receipt,issue,transfer,reversal', 'warehouse_id' => 'required_unless:kind,reversal|nullable|integer|exists:inventory_warehouses,id', 'target_warehouse_id' => 'required_if:kind,transfer|nullable|integer|exists:inventory_warehouses,id', 'request_id' => 'required_if:kind,issue|nullable|integer|exists:operations_requests,id', 'reversal_of' => 'required_if:kind,reversal|nullable|integer|exists:inventory_movements,id', 'items' => 'required_unless:kind,reversal|array|min:1|max:100', 'items.*.item_id' => 'required|integer|distinct|exists:inventory_items,id', 'items.*.quantity' => 'required|string|max:20', 'reason' => 'required|string|max:2000']);
        $service->post($r->user(), $v);

        return back()->with('success', 'سند گردش انبار ثبت شد.');
    }
}
