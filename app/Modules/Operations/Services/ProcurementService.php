<?php

namespace App\Modules\Operations\Services;

use App\Core\Audit\Services\AuditService;
use App\Core\ExternalParties\Models\ExternalContact;
use App\Core\ExternalParties\Models\ExternalOrganization;
use App\Models\User;
use App\Modules\Operations\Models\BusinessRequest;
use App\Modules\Operations\Models\ProcurementCase;
use App\Modules\Operations\Models\ProcurementQuote;
use App\Modules\Sales\Services\SalesCalculator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ProcurementService
{
    private function guard(User $u): void
    {
        abort_unless(app(OperationsAccess::class)->staff($u, 'procurement'), 403);
    }

    public function create(User $u, array $v): ProcurementCase
    {
        $this->guard($u);

        return DB::transaction(function () use ($u, $v) {
            $request = BusinessRequest::whereKey($v['request_id'])->lockForUpdate()->firstOrFail();
            abort_unless($request->kind === 'purchase' && $request->status === 'approved', 409, 'پروندهٔ تأمین فقط برای درخواست خرید تأییدشده ایجاد می‌شود.');
            $prior = ProcurementCase::where('request_id', $request->id)->first();
            if ($prior) {
                return $prior;
            }
            $case = ProcurementCase::create(['request_id' => $request->id, 'created_by' => $u->id, 'title' => $request->title, 'description' => $v['description'] ?? null, 'due_on' => $v['due_on'] ?? null]);
            app(AuditService::class)->record('procurement.case.created', $case);

            return $case;
        });
    }

    public function quote(User $u, ProcurementCase $case, array $v, ?ProcurementQuote $quote = null): ProcurementQuote
    {
        $this->guard($u);

        return DB::transaction(function () use ($u, $case, $v, $quote) {
            $case = ProcurementCase::whereKey($case->id)->lockForUpdate()->firstOrFail();
            abort_if($case->revision !== (int) $v['case_revision'], 409);
            abort_unless($case->status === 'open' && ! $case->order_request_id, 409, 'برای پروندهٔ دارای سفارش، پیشنهادها قابل تغییر نیستند.');
            $organization = empty($v['external_organization_id']) ? null : ExternalOrganization::where('status', 'active')->findOrFail($v['external_organization_id']);
            $contact = empty($v['external_contact_id']) ? null : ExternalContact::where('status', 'active')->findOrFail($v['external_contact_id']);
            if (! $organization && ! $contact) {
                throw ValidationException::withMessages(['supplier' => 'سازمان یا شخص تأمین‌کننده را انتخاب کنید.']);
            }
            if ($contact && $organization && (int) $contact->external_organization_id !== $organization->id) {
                throw ValidationException::withMessages(['external_contact_id' => 'شخص انتخاب‌شده متعلق به این سازمان نیست.']);
            }
            $totals = app(SalesCalculator::class)->calculate($v['lines'], $v['currency'], 'half_up');
            $row = $quote ? ProcurementQuote::whereKey($quote->id)->lockForUpdate()->firstOrFail() : new ProcurementQuote(['case_id' => $case->id]);
            abort_if($row->case_id !== $case->id, 404);
            if ($row->exists) {
                abort_if($row->revision !== (int) $v['revision'], 409);
                $row->revision++;
            }
            $row->fill(['external_organization_id' => $organization?->id, 'external_contact_id' => $contact?->id, 'supplier_snapshot' => ['organization' => $organization?->name, 'contact' => $contact?->name, 'phone' => $contact?->phone ?? $organization?->phone, 'email' => $contact?->email ?? $organization?->email], 'reference' => $v['reference'], 'currency' => $v['currency'], 'lines' => $totals['lines'], 'total_rial' => $totals['total_rial'], 'valid_until' => $v['valid_until'], 'delivery_days' => $v['delivery_days'], 'terms' => $v['terms'] ?? null, 'recorded_by' => $u->id]);
            $row->save();
            $case->increment('revision');
            app(AuditService::class)->record('procurement.quote.saved', $row, null, ['revision' => $row->revision]);

            return $row;
        });
    }

    public function order(User $u, ProcurementCase $case, ProcurementQuote $quote, int $revision, string $reason): BusinessRequest
    {
        $this->guard($u);

        return DB::transaction(function () use ($u, $case, $quote, $revision, $reason) {
            $case = ProcurementCase::whereKey($case->id)->lockForUpdate()->firstOrFail();
            abort_if($case->revision !== $revision, 409);
            abort_unless($case->status === 'open' && ! $case->order_request_id, 409);
            $quote = ProcurementQuote::whereKey($quote->id)->where('case_id', $case->id)->firstOrFail();
            if ($quote->valid_until < now('Asia/Tehran')->toDateString()) {
                throw ValidationException::withMessages(['quote' => 'اعتبار پیشنهاد انتخاب‌شده تمام شده است.']);
            }
            $source = BusinessRequest::findOrFail($case->request_id);
            abort_unless($source->status === 'approved', 409);
            $department = app(OperationsAccess::class)->config()['procurement']['department_id'];
            $request = BusinessRequest::create(['requester_id' => $u->id, 'department_id' => $department, 'kind' => 'purchase_order', 'title' => 'سفارش خرید: '.$case->title, 'payload' => ['case_id' => $case->id, 'quote_id' => $quote->id, 'quote_revision' => $quote->revision, 'supplier' => $quote->supplier_snapshot, 'currency' => $quote->currency, 'items' => $quote->lines, 'total_rial' => (string) $quote->total_rial, 'valid_until' => $quote->valid_until, 'delivery_days' => $quote->delivery_days, 'terms' => $quote->terms, 'selection_reason' => $reason]]);
            $request->events()->create(['actor_id' => $u->id, 'generation' => 0, 'action' => 'saved', 'note' => 'انتخاب پیشنهاد با دلیل ثبت شد.', 'created_at' => now()]);
            $case->update(['order_request_id' => $request->id, 'revision' => $case->revision + 1]);
            app(AuditService::class)->record('procurement.order.drafted', $request, null, ['case_id' => $case->id, 'quote_id' => $quote->id]);

            return $request;
        });
    }

    public function validateOrder(array $payload): array
    {
        $case = ProcurementCase::findOrFail($payload['case_id'] ?? 0);
        $quote = ProcurementQuote::where('case_id', $case->id)->findOrFail($payload['quote_id'] ?? 0);
        abort_unless($quote->revision === (int) ($payload['quote_revision'] ?? 0), 409);
        if ($quote->valid_until < now('Asia/Tehran')->toDateString()) {
            throw ValidationException::withMessages(['quote' => 'اعتبار پیشنهاد سفارش تمام شده است.']);
        }

        return ['case_id' => $case->id, 'quote_id' => $quote->id, 'quote_revision' => $quote->revision, 'supplier' => $quote->supplier_snapshot, 'currency' => $quote->currency, 'items' => $quote->lines, 'total_rial' => (string) $quote->total_rial, 'valid_until' => $quote->valid_until, 'delivery_days' => $quote->delivery_days, 'terms' => $quote->terms, 'selection_reason' => (string) ($payload['selection_reason'] ?? '')];
    }

    public function approved(BusinessRequest $request, User $actor): void
    {
        $this->validateOrder($request->payload);
        $case = ProcurementCase::where('order_request_id', $request->id)->lockForUpdate()->firstOrFail();
        abort_unless($case->status === 'open', 409);
        $source = BusinessRequest::whereKey($case->request_id)->lockForUpdate()->firstOrFail();
        abort_unless($source->status === 'approved', 409);
        $case->update(['status' => 'ordered', 'revision' => $case->revision + 1]);
        $source->update(['status' => 'fulfilled', 'fulfilled_at' => now(), 'revision' => $source->revision + 1]);
        $source->events()->create(['actor_id' => $actor->id, 'generation' => $source->generation, 'action' => 'fulfilled', 'note' => 'سفارش خرید پس از تأیید نهایی ثبت شد؛ رسید فیزیکی کالا مستقل است.', 'created_at' => now()]);
    }

    public function released(BusinessRequest $request): void
    {
        if ($request->status !== 'returned') {
            ProcurementCase::where('order_request_id', $request->id)->update(['order_request_id' => null, 'revision' => DB::raw('revision+1')]);
        }
    }
}
