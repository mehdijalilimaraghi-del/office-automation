<?php

namespace App\Modules\Operations\Http\Controllers;

use App\Core\Departments\Models\Department;
use App\Http\Controllers\Controller;
use App\Modules\Documents\Services\DocumentService;
use App\Modules\Operations\Models\AssetCategory;
use App\Modules\Operations\Models\BusinessRequest;
use App\Modules\Operations\Models\InventoryItem;
use App\Modules\Operations\Models\LeavePolicy;
use App\Modules\Operations\Models\OrganizationAsset;
use App\Modules\Operations\Models\Warehouse;
use App\Modules\Operations\Services\AssetService;
use App\Modules\Operations\Services\LeaveService;
use App\Modules\Operations\Services\OperationsAccess;
use App\Modules\Operations\Services\RequestService;
use Illuminate\Http\Request;
use Inertia\Inertia;

final class RequestController extends Controller
{
    private function guard(Request $r): void
    {
        app(OperationsController::class)->guard($r);
    }

    public function index(Request $r)
    {
        $this->guard($r);
        $v = $r->validate(['kind' => 'nullable|in:personnel,leave,purchase,purchase_order,stock,asset,maintenance', 'status' => 'nullable|in:draft,submitted,returned,rejected,approved,withdrawn,fulfilled,cancelled', 'q' => 'nullable|string|max:150']);
        $q = app(OperationsAccess::class)->visible($r->user())->when($v['kind'] ?? null, fn ($q, $kind) => $q->where('kind', $kind))->when($v['status'] ?? null, fn ($q, $status) => $q->where('status', $status))->when($v['q'] ?? null, fn ($q, $term) => $q->where('title', 'like', '%'.str_replace(['[', '%', '_'], ['[[]', '[%]', '[_]'], $term).'%'));

        return Inertia::render('Operations/Requests/Index', ['requests' => $q->with('requester:id,name')->latest('updated_at')->paginate(25)->withQueryString(), 'filters' => $v]);
    }

    public function form(Request $r, ?BusinessRequest $record = null)
    {
        $this->guard($r);
        if ($record) {
            abort_if($record->kind === 'purchase_order', 409, 'سفارش از پیشنهاد تأمین‌کننده ساخته شده و از این فرم قابل ویرایش نیست.');
            abort_unless($record->requester_id === $r->user()->id && in_array($record->status, ['draft', 'returned'], true), 403);
        }
        $departments = Department::where('is_active', true)->where(fn ($q) => $q->whereHas('members', fn ($q) => $q->where('users.id', $r->user()->id))->orWhere('manager_id', $r->user()->id))->get(['id', 'name']);

        return Inertia::render('Operations/Requests/Form', ['record' => $record, 'payload' => $record?->payload, 'departments' => $departments, 'leavePolicies' => LeavePolicy::where('is_active', true)->get(['id', 'name', 'day_minutes', 'deducts_balance']), 'assetCategories' => AssetCategory::where('is_active', true)->get(['id', 'name']), 'assets' => app(AssetService::class)->visible($r->user())->where('state', '!=', 'retired')->get(['id', 'name', 'code']), 'warehouses' => Warehouse::where('is_active', true)->get(['id', 'name']), 'inventoryItems' => InventoryItem::where('is_active', true)->get(['id', 'name', 'unit']), 'configuration' => app(OperationsAccess::class)->config()]);
    }

    public function save(Request $r, RequestService $service, ?BusinessRequest $record = null)
    {
        $this->guard($r);
        $v = $r->validate(['revision' => ($record ? 'required' : 'nullable').'|integer|min:1', 'kind' => 'required|in:personnel,leave,purchase,stock,asset,maintenance', 'title' => 'required|string|max:255', 'department_id' => 'required|integer|exists:departments,id', 'payload' => 'required|array']);
        $result = $service->save($r->user(), $v, $record);

        return redirect()->route('operations.requests.show', $result)->with('success', 'درخواست ذخیره شد.');
    }

    public function show(Request $r, BusinessRequest $record)
    {
        $this->guard($r);
        $access = app(OperationsAccess::class);
        abort_unless($access->view($r->user(), $record), 404);
        $record->load(['requester:id,name', 'department:id,name']);

        return Inertia::render('Operations/Requests/Show', ['record' => $record, 'payload' => $record->payload, 'assetLabel' => $record->kind === 'maintenance' ? OrganizationAsset::find($record->payload['asset_id'])?->name : ($record->kind === 'asset' ? AssetCategory::find($record->payload['asset_category_id'])?->name : null), 'stockWarehouse' => $record->kind === 'stock' ? Warehouse::find($record->payload['warehouse_id'])?->name : null, 'stockItems' => $record->kind === 'stock' ? InventoryItem::whereIn('id', array_column($record->payload['items'], 'item_id'))->get(['id', 'name', 'unit']) : [], 'events' => $record->events()->with('actor:id,name')->orderBy('id')->get(), 'documents' => $record->documents()->with('document.latestVersion')->get()->map(fn ($l) => ['id' => $l->document_id, 'title' => $l->document?->title, 'purpose' => $l->purpose]), 'canSubmit' => $record->requester_id === $r->user()->id && in_array($record->status, ['draft', 'returned'], true), 'canEdit' => $record->kind !== 'purchase_order' && $record->requester_id === $r->user()->id && in_array($record->status, ['draft', 'returned'], true), 'canDecide' => $access->pending($r->user())->whereKey($record->id)->exists(), 'canWithdraw' => $record->requester_id === $r->user()->id && in_array($record->status, ['draft', 'returned', 'submitted'], true), 'canFulfillPersonnel' => $record->kind === 'personnel' && $record->status === 'approved' && $access->staff($r->user(), 'hr'), 'canRespond' => $record->status === 'approved' && $access->staff($r->user(), OperationsAccess::KINDS[$record->kind]), 'canRevokeLeave' => $record->kind === 'leave' && $record->status === 'approved' && $access->staff($r->user(), 'hr')]);
    }

    public function submit(Request $r, BusinessRequest $record, RequestService $service)
    {
        $this->guard($r);
        $v = $r->validate(['revision' => 'required|integer|min:1']);
        $service->submit($r->user(), $record, $v['revision']);

        return back()->with('success', 'درخواست برای تأیید ارسال شد.');
    }

    public function decide(Request $r, BusinessRequest $record, RequestService $service)
    {
        $this->guard($r);
        $v = $r->validate(['revision' => 'required|integer|min:1', 'decision' => 'required|in:approve,return,reject', 'note' => 'required_unless:decision,approve|nullable|string|max:4000']);
        $service->decide($r->user(), $record, $v['revision'], $v['decision'], $v['note'] ?? null);

        return back()->with('success', 'نتیجهٔ بررسی ثبت شد.');
    }

    public function withdraw(Request $r, BusinessRequest $record, RequestService $service)
    {
        $this->guard($r);
        $v = $r->validate(['revision' => 'required|integer|min:1', 'reason' => 'required|string|max:2000']);
        $service->withdraw($r->user(), $record, $v['revision'], $v['reason']);

        return back()->with('success', 'درخواست با حفظ سابقه پس گرفته شد.');
    }

    public function revokeLeave(Request $r, BusinessRequest $record, LeaveService $service)
    {
        $this->guard($r);
        $v = $r->validate(['revision' => 'required|integer|min:1', 'reason' => 'required|string|max:2000']);
        $service->revokeApproved($r->user(), $record, $v['revision'], $v['reason']);

        return back()->with('success', 'مرخصی لغو و مانده با سند برگشتی اصلاح شد.');
    }

    public function upload(Request $r, BusinessRequest $record, DocumentService $documents)
    {
        $this->guard($r);
        $v = $r->validate(['revision' => 'required|integer|min:1', 'title' => 'required|string|max:255', 'purpose' => 'nullable|in:request,response', 'file' => 'required|file|max:10240|mimes:pdf,png,jpg,jpeg,webp,doc,docx,xls,xlsx,txt']);
        abort_if($record->revision !== (int) $v['revision'], 409);
        $documents->create(['title' => $v['title']], $r->file('file'), $r->user(), $record, $v['purpose'] ?? 'request');

        return back()->with('success', 'پیوست خصوصی ثبت شد.');
    }

    public function fulfillPersonnel(Request $r, BusinessRequest $record, RequestService $service)
    {
        $this->guard($r);
        $v = $r->validate(['revision' => 'required|integer|min:1', 'reason' => 'required|string|max:2000']);
        $service->fulfillPersonnel($r->user(), $record, $v['revision'], $v['reason']);

        return back()->with('success', 'انجام درخواست پرسنلی با سابقه ثبت شد.');
    }
}
