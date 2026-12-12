<?php

namespace App\Modules\Operations\Http\Controllers;

use App\Core\Audit\Services\AuditService;
use App\Http\Controllers\Controller;
use App\Modules\Operations\Models\AssetCategory;
use App\Modules\Operations\Models\BusinessRequest;
use App\Modules\Operations\Models\OrganizationAsset;
use App\Modules\Operations\Services\AssetService;
use App\Modules\Operations\Services\OperationsAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

final class AssetController extends Controller
{
    private function guard(Request $r, bool $staff = false): void
    {
        app(OperationsController::class)->guard($r);
        if ($staff) {
            abort_unless(app(OperationsAccess::class)->staff($r->user(), 'assets'), 403);
        }
    }

    public function index(Request $r, AssetService $service)
    {
        $this->guard($r);
        $v = $r->validate(['q' => 'nullable|string|max:150', 'state' => 'nullable|in:available,assigned,maintenance,retired']);

        return Inertia::render('Operations/Assets/Index', ['assets' => $service->visible($r->user())->with(['category:id,name', 'assignee:id,name', 'department:id,name'])->when($v['q'] ?? null, fn ($q, $term) => $q->where(fn ($q) => $q->where('name', 'like', '%'.str_replace(['[', '%', '_'], ['[[]', '[%]', '[_]'], $term).'%')->orWhere('code', $term)))->when($v['state'] ?? null, fn ($q, $state) => $q->where('state', $state))->latest('id')->paginate(25)->withQueryString(), 'filters' => $v, 'canManage' => app(OperationsAccess::class)->staff($r->user(), 'assets')]);
    }

    public function form(Request $r, ?OrganizationAsset $asset = null)
    {
        $this->guard($r, true);

        return Inertia::render('Operations/Assets/Form', ['asset' => $asset, 'categories' => AssetCategory::where('is_active', true)->orderBy('name')->get(['id', 'name'])]);
    }

    public function save(Request $r, AssetService $service, ?OrganizationAsset $asset = null)
    {
        $this->guard($r, true);
        $v = $r->validate(['revision' => ($asset ? 'required' : 'nullable').'|integer|min:1', 'code' => 'required|string|max:60', 'name' => 'required|string|max:255', 'category_id' => 'required|integer|exists:asset_categories,id', 'serial_number' => 'nullable|string|max:150', 'purchased_on' => 'nullable|date_format:Y-m-d', 'warranty_until' => 'nullable|date_format:Y-m-d', 'next_service_on' => 'nullable|date_format:Y-m-d', 'description' => 'nullable|string|max:10000']);
        $row = $service->save($r->user(), $v, $asset);

        return redirect()->route('operations.assets.show', $row)->with('success', 'دارایی ذخیره شد.');
    }

    public function show(Request $r, OrganizationAsset $asset, AssetService $service)
    {
        $this->guard($r);
        abort_unless($service->visible($r->user())->whereKey($asset->id)->exists(), 404);
        $staff = app(OperationsAccess::class)->staff($r->user(), 'assets');

        return Inertia::render('Operations/Assets/Show', ['asset' => $asset->load(['category:id,name', 'assignee:id,name', 'department:id,name']), 'events' => $asset->events()->with('actor:id,name')->latest('id')->paginate(25)->withQueryString(), 'canManage' => $staff, 'canRetire' => app(OperationsAccess::class)->manager($r->user(), 'assets'), 'requests' => $staff ? BusinessRequest::where('status', 'approved')->whereIn('kind', ['asset', 'maintenance'])->latest('id')->limit(200)->get()->filter(fn ($row) => $row->kind === 'asset' ? (int) $row->payload['asset_category_id'] === $asset->category_id : (int) $row->payload['asset_id'] === $asset->id)->map(fn ($row) => ['id' => $row->id, 'title' => $row->title, 'kind' => $row->kind, 'requester' => $row->requester?->name])->values() : []]);
    }

    public function act(Request $r, OrganizationAsset $asset, AssetService $service)
    {
        $this->guard($r, true);
        $v = $r->validate(['revision' => 'required|integer|min:1', 'request_key' => 'required|uuid', 'action' => 'required|in:assign,return,maintenance_start,maintenance_complete,retire', 'request_id' => 'required_if:action,assign|nullable|integer|exists:operations_requests,id', 'next_service_on' => 'nullable|date_format:Y-m-d', 'reason' => 'required|string|max:2000']);
        $service->act($r->user(), $asset, $v);

        return back()->with('success', 'گردش دارایی با سابقه ثبت شد.');
    }

    public function categories(Request $r)
    {
        $this->guard($r, true);

        return Inertia::render('Operations/Assets/Categories', ['categories' => AssetCategory::orderBy('name')->get(), 'canManage' => app(OperationsAccess::class)->manager($r->user(), 'assets')]);
    }

    public function saveCategory(Request $r, ?AssetCategory $category = null)
    {
        $this->guard($r, true);
        abort_unless(app(OperationsAccess::class)->manager($r->user(), 'assets'), 403);
        $v = $r->validate(['revision' => ($category ? 'required' : 'nullable').'|integer|min:1', 'name' => 'required|string|max:150', 'is_active' => 'required|boolean']);
        DB::transaction(function () use ($v, $category) {
            $row = $category ? AssetCategory::whereKey($category->id)->lockForUpdate()->firstOrFail() : new AssetCategory;
            if ($row->exists) {
                abort_if($row->revision !== (int) $v['revision'], 409);
                $row->revision++;
            }
            $row->fill(collect($v)->except('revision')->all());
            $row->save();
            app(AuditService::class)->record('assets.category.saved', $row);
        });

        return back()->with('success', 'دستهٔ دارایی ذخیره شد.');
    }
}
