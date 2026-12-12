<?php

namespace App\Modules\Operations\Http\Controllers;

use App\Core\ExternalParties\Models\ExternalContact;
use App\Core\ExternalParties\Models\ExternalOrganization;
use App\Http\Controllers\Controller;
use App\Modules\Operations\Models\BusinessRequest;
use App\Modules\Operations\Models\ProcurementCase;
use App\Modules\Operations\Models\ProcurementQuote;
use App\Modules\Operations\Services\OperationsAccess;
use App\Modules\Operations\Services\ProcurementService;
use Illuminate\Http\Request;
use Inertia\Inertia;

final class ProcurementController extends Controller
{
    private function guard(Request $r): void
    {
        app(OperationsController::class)->guard($r);
        abort_unless(app(OperationsAccess::class)->staff($r->user(), 'procurement'), 403);
    }

    public function index(Request $r)
    {
        $this->guard($r);
        $v = $r->validate(['q' => 'nullable|string|max:150', 'status' => 'nullable|in:open,ordered']);

        return Inertia::render('Operations/Procurement/Index', ['cases' => ProcurementCase::with('request.requester:id,name')->when($v['q'] ?? null, fn ($q, $term) => $q->where('title', 'like', '%'.str_replace(['[', '%', '_'], ['[[]', '[%]', '[_]'], $term).'%'))->when($v['status'] ?? null, fn ($q, $status) => $q->where('status', $status))->latest('id')->paginate(25)->withQueryString(), 'filters' => $v, 'approvedRequests' => BusinessRequest::where('kind', 'purchase')->where('status', 'approved')->whereNotIn('id', ProcurementCase::select('request_id'))->latest('id')->limit(100)->get(['id', 'title'])]);
    }

    public function create(Request $r, ProcurementService $service)
    {
        $this->guard($r);
        $v = $r->validate(['request_id' => 'required|integer|exists:operations_requests,id', 'due_on' => 'nullable|date_format:Y-m-d', 'description' => 'nullable|string|max:10000']);
        $case = $service->create($r->user(), $v);

        return redirect()->route('operations.procurement.show', $case)->with('success', 'پروندهٔ تأمین ایجاد شد.');
    }

    public function show(Request $r, ProcurementCase $record)
    {
        $this->guard($r);

        return Inertia::render('Operations/Procurement/Show', ['record' => $record, 'request' => $record->request, 'requestPayload' => $record->request->payload, 'quotes' => $record->quotes()->orderBy('total_rial')->get(), 'organizations' => ExternalOrganization::where('status', 'active')->orderBy('name')->get(['id', 'name']), 'contacts' => ExternalContact::where('status', 'active')->orderBy('name')->get(['id', 'name', 'external_organization_id'])]);
    }

    public function quote(Request $r, ProcurementCase $record, ProcurementService $service, ?ProcurementQuote $quote = null)
    {
        $this->guard($r);
        $v = $r->validate(['case_revision' => 'required|integer|min:1', 'revision' => ($quote ? 'required' : 'nullable').'|integer|min:1', 'external_organization_id' => 'nullable|integer|exists:external_organizations,id', 'external_contact_id' => 'nullable|integer|exists:external_contacts,id', 'reference' => 'required|string|max:100', 'currency' => 'required|in:IRR,IRT', 'valid_until' => 'required|date_format:Y-m-d|after_or_equal:today', 'delivery_days' => 'required|integer|between:0,3650', 'terms' => 'nullable|string|max:10000', 'lines' => 'required|array|min:1|max:100', 'lines.*.name' => 'required|string|max:255', 'lines.*.quantity' => 'required|string|max:20', 'lines.*.unit_price' => 'required|string|max:20', 'lines.*.discount_bps' => 'required|integer|between:0,10000', 'lines.*.tax_bps' => 'required|integer|between:0,10000']);
        $service->quote($r->user(), $record, $v, $quote);

        return back()->with('success', 'پیشنهاد تأمین‌کننده ذخیره شد.');
    }

    public function order(Request $r, ProcurementCase $record, ProcurementQuote $quote, ProcurementService $service)
    {
        $this->guard($r);
        $v = $r->validate(['revision' => 'required|integer|min:1', 'reason' => 'required|string|max:4000']);
        $request = $service->order($r->user(), $record, $quote, $v['revision'], $v['reason']);

        return redirect()->route('operations.requests.show', $request)->with('success', 'پیش‌نویس سفارش ساخته شد؛ برای تأیید ارسال کنید.');
    }
}
