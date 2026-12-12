<?php

namespace App\Modules\Sales\Services;

use App\Core\Settings\Services\SystemSettingsService;
use App\Models\User;
use App\Modules\Sales\Models\CatalogItem;
use App\Modules\Sales\Models\Customer;
use App\Modules\Sales\Models\SalesDocument;
use App\Modules\Sales\Notifications\SalesApprovalRequested;
use App\Modules\Workflows\Services\ApprovalChainService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SalesDocumentService
{
    public function __construct(private SalesAccess $access, private SalesCalculator $calculator, private SalesSettingsService $settings, private InvoiceReferenceService $references) {}

    public function event(SalesDocument $d, User $u, string $action, ?string $note = null, array $facts = []): void
    {
        $d->events()->create(['actor_id' => $u->id, 'approval_generation' => $d->approval_generation ?? 0, 'action' => $action, 'revision' => $d->revision, 'note' => $note, 'facts' => $facts]);
    }

    public function save(array $data, User $u, ?SalesDocument $existing = null): SalesDocument
    {
        abort_unless($this->access->staff($u), 403);

        return DB::transaction(function () use ($data, $u, $existing) {
            $d = $existing ? $this->references->lock($existing->id) : new SalesDocument;
            if ($existing) {
                abort_unless($this->access->document($u, $d), 403);
                abort_unless(in_array($d->status, ['draft', 'returned'], true), 409, 'سند در گردش یا تأییدشده قابل ویرایش نیست.');
                $this->revision($d, $data);
            }
            $isReference = $existing && $d->invoice_subject !== 'original';
            $customer = Customer::when(! $isReference, fn ($q) => $q->where('is_active', true))->findOrFail($data['customer_id']);
            abort_unless($this->access->customer($u, $customer), 403);
            $before = $existing ? $d->toArray() : null;
            $s = $this->access->configuration();
            $rows = [];
            if ($isReference) {
                $rows = $this->references->rows($d, $data['lines'], $s);
            } else {
                foreach ($data['lines'] as $line) {
                    $product = empty($line['catalog_item_id']) ? null : CatalogItem::where('is_active', true)->findOrFail($line['catalog_item_id']);
                    if ($s['pricing_mode'] === 'catalog' && ! $product) {
                        throw ValidationException::withMessages(['lines' => 'در حالت فهرست قیمت، انتخاب کالا یا خدمت برای هر ردیف الزامی است.']);
                    }
                    $price = $product && $s['pricing_mode'] === 'catalog' && ! $s['allow_price_override'] ? $product->price_rial : $this->calculator->money((string) $line['unit_price'], $s['currency']);
                    $rows[] = ['catalog_item_id' => $product?->id, 'description' => $line['description'], 'kind' => $product?->kind ?? $line['kind'], 'unit' => $product?->unit ?? $line['unit'], 'tax_service_id' => $product?->tax_service_id ?? ($line['tax_service_id'] ?? null), 'tax_unit_code' => $product?->tax_unit_code ?? ($line['tax_unit_code'] ?? null), 'quantity' => (string) $line['quantity'], 'unit_price' => (string) $price, 'discount_bps' => (int) $line['discount_bps'], 'tax_bps' => (int) $line['tax_bps']];
                }
            }
            $rounding = $isReference ? $d->rounding : $s['rounding'];
            $totals = $this->calculator->calculate($rows, 'IRR', $rounding);
            $issuerValues = app(SystemSettingsService::class)->get(['organization.name' => 'نام سازمان', 'organization.address' => null, 'organization.phone' => null, 'organization.email' => null, 'organization.national_id' => null, 'organization.economic_code' => null, 'organization.postal_code' => null]);
            $issuer = [];
            foreach ($issuerValues as $key => $value) {
                $issuer[substr($key, 13)] = $value;
            }
            if ($isReference) {
                $issuer = $d->issuer_snapshot;
            }
            $d->fill(array_merge($totals, ['tax_configuration' => ($existing ? $d->kind : $data['kind']) === 'invoice' ? ($data['tax_configuration'] ?? null) : null, 'issuer_snapshot' => $issuer, 'customer_id' => $customer->id, 'created_by' => $existing ? $d->created_by : $u->id, 'kind' => $existing ? $d->kind : $data['kind'], 'subject' => $data['subject'], 'status' => 'draft', 'currency' => $isReference ? $d->currency : $s['currency'], 'rounding' => $rounding, 'terms' => $data['terms'] ?? null, 'valid_until' => $data['valid_until'] ?? null, 'customer_snapshot' => $isReference ? $d->customer_snapshot : $customer->only(['name', 'national_id', 'economic_code', 'postal_code', 'billing_address']), 'revision' => $existing ? $d->revision + 1 : 1, 'approval_policy' => null, 'approval_step' => 0, 'current_approver_id' => null, 'approval_department_id' => null, 'submitted_at' => null, 'approved_at' => null]));
            if ($isReference) {
                $this->references->assertContent($d);
            }
            $d->save();
            $this->event($d, $u, $existing ? 'updated' : 'created', null, $before ? ['previous' => $before] : []);

            return $d;
        });
    }

    public function revision(SalesDocument $d, array $data): void
    {
        abort_if($d->revision !== (int) $data['revision'], 409, 'این سند تغییر کرده است؛ صفحه را تازه‌سازی کنید.');
    }

    private function assign(SalesDocument $d, array $step): void
    {
        $d->current_approver_id = $step['type'] === 'user' ? $step['id'] : null;
        $d->approval_department_id = $step['type'] === 'department' ? $step['id'] : null;
    }

    public function submit(SalesDocument $document, User $u, int $revision): SalesDocument
    {
        return DB::transaction(function () use ($document, $u, $revision) {
            $d = $this->references->lock($document->id);
            abort_unless($this->access->customer($u, $d->customer), 403);
            $this->revision($d, ['revision' => $revision]);
            abort_unless(in_array($d->status, ['draft', 'returned'], true) && in_array($d->kind, ['quotation', 'invoice'], true), 409);
            if ($d->invoice_subject !== 'original') {
                $this->references->assertReady($d);
            }
            $s = $this->access->configuration();
            $steps = $this->settings->steps($s['approvals'][$d->kind] ?? [], $d->kind);
            $d->approval_policy = $steps;
            $d->approval_step = 0;
            $d->approval_generation = ($d->approval_generation ?? 0) + 1;
            $d->status = 'submitted';
            $d->submitted_at = now();
            $d->revision++;
            $this->assign($d, $steps[0]);
            $d->save();
            $this->event($d, $u, 'submitted', null, ['steps' => $steps]);
            $this->settings->actor($steps[0])->notify(new SalesApprovalRequested($d->id, $d->subject));

            return $d;
        });
    }

    public function decide(SalesDocument $document, User $u, int $revision, string $decision, ?string $note): SalesDocument
    {
        return DB::transaction(function () use ($document, $u, $revision, $decision, $note) {
            $d = $this->references->lock($document->id);
            $this->revision($d, ['revision' => $revision]);
            abort_unless($u->isActive() && $this->access->pending($u)->whereKey($d->id)->exists(), 403);
            if (! in_array($decision, ['approve', 'return', 'reject'], true)) {
                abort(422);
            }
            if ($decision !== 'approve' && ! filled($note)) {
                throw ValidationException::withMessages(['note' => 'برای رد یا بازگرداندن، توضیح بنویسید.']);
            }
            if ($d->approval_step > 0 && $d->events()->where('action', 'approved_step')->where('approval_generation', $d->approval_generation)->where('actor_id', $u->id)->exists()) {
                throw ValidationException::withMessages(['approval' => 'مدیر مرحلهٔ نهایی باید با تأییدکنندهٔ اولیه متفاوت باشد.']);
            }
            if ($decision === 'approve' && $d->invoice_subject !== 'original') {
                $this->references->assertReady($d);
            }
            $plan = $decision === 'approve' ? app(ApprovalChainService::class)->approve($d->approval_policy, $d->approval_step, $u, $d->events()->where('action', 'approved_step')->where('approval_generation', $d->approval_generation)->pluck('actor_id')->all()) : null;
            $d->revision++;
            if ($decision === 'approve') {
                $this->event($d, $u, 'approved_step', $note, ['step' => $d->approval_step]);
                $next = $plan['next_position'];
                if (! $plan['completed']) {
                    $step = $d->approval_policy[$next];
                    $actor = $plan['next_actor'];
                    if ($actor->id === $u->id) {
                        throw ValidationException::withMessages(['approval' => 'تأیید نهایی نیازمند مدیر متفاوت است.']);
                    }$d->approval_step = $next;
                    $this->assign($d, $step);
                    $actor->notify(new SalesApprovalRequested($d->id, $d->subject));
                } else {
                    $d->status = 'approved';
                    $d->approved_at = now();
                    $d->current_approver_id = null;
                    $d->approval_department_id = null;
                    $this->event($d, $u, 'approved', $note);
                }
            } else {
                $d->status = $decision === 'return' ? 'returned' : 'rejected';
                $d->current_approver_id = null;
                $d->approval_department_id = null;
                $this->event($d, $u, $d->status, $note);
            }
            $d->save();

            return $d;
        });
    }

    public function convert(SalesDocument $document, User $u, int $revision, string $kind): SalesDocument
    {
        return DB::transaction(function () use ($document, $u, $revision, $kind) {
            $d = $this->references->lock($document->id);
            abort_unless($this->access->customer($u, $d->customer), 403);
            $this->revision($d, ['revision' => $revision]);
            $invoiceRevision = $d->kind === 'invoice' && $d->status === 'approved' && $kind === 'invoice' && (! $d->taxDispatch || in_array($d->taxDispatch->status, ['rejected', 'tax_timeout'], true));
            abort_unless($invoiceRevision || ($d->kind === 'quotation' && $d->status === 'accepted' && $kind === 'order') || ($d->kind === 'order' && $d->status === 'approved' && $kind === 'invoice') || ($d->kind === 'quotation' && $d->status === 'approved' && $kind === 'quotation'), 409);
            if ($kind !== 'quotation' && SalesDocument::where('source_id', $d->id)->where('kind', $kind)->exists()) {
                throw ValidationException::withMessages(['document' => 'این تبدیل قبلاً انجام شده است.']);
            }
            if ($invoiceRevision && $d->invoice_subject !== 'original') {
                $this->references->assertReady($d);
            }
            $new = $d->replicate(['approval_policy', 'submitted_at', 'approved_at']);
            $new->unsetRelation('taxDispatch');
            $new->source_id = $d->id;
            $new->created_by = $u->id;
            $new->kind = $kind;
            $new->revision = 1;
            $new->status = $kind === 'order' ? 'approved' : 'draft';
            $new->approval_step = 0;
            $new->approval_generation = 0;
            $new->current_approver_id = null;
            $new->approval_department_id = null;
            $new->save();
            $this->event($new, $u, 'converted', null, ['source_id' => $d->id]);
            if ($invoiceRevision) {
                $d->update(['status' => 'superseded', 'revision' => $d->revision + 1]);
                $this->event($d, $u, 'superseded', null, ['replacement_id' => $new->id]);
            }

            return $new;
        });
    }

    public function referenceInvoice(SalesDocument $document, User $actor, int $revision, string $subject, string $reason): SalesDocument
    {
        return DB::transaction(function () use ($document, $actor, $revision, $subject, $reason) {
            $parent = $this->references->lock($document->id);
            abort_unless($this->access->customer($actor, $parent->customer), 403);
            $this->revision($parent, ['revision' => $revision]);
            $dispatch = $this->references->assertAvailable($parent, $subject);
            $new = $parent->replicate(['approval_policy', 'submitted_at', 'approved_at']);
            $new->setRelations([]);
            $new->forceFill(['source_id' => $parent->id, 'reference_document_id' => $parent->id, 'invoice_root_id' => $this->references->root($parent), 'invoice_subject' => $subject, 'created_by' => $actor->id, 'status' => 'draft', 'revision' => 1, 'approval_generation' => 0, 'approval_step' => 0, 'current_approver_id' => null, 'approval_department_id' => null]);
            $lines = $parent->lines;
            foreach ($lines as $index => &$line) {
                $line['reference_line'] = $index;
            }unset($line);
            $new->lines = $lines;
            $new->save();
            $this->event($new, $actor, 'reference_drafted', $reason, ['subject' => $subject, 'reference_id' => $parent->id, 'reference_tax_id' => $dispatch->tax_id]);

            return $new;
        });
    }

    public function withdrawReference(SalesDocument $document, User $actor, int $revision, string $reason): SalesDocument
    {
        return DB::transaction(function () use ($document, $actor, $revision, $reason) {
            $doc = $this->references->lock($document->id);
            abort_unless($this->access->customer($actor, $doc->customer), 403);
            $this->revision($doc, ['revision' => $revision]);
            abort_unless($doc->invoice_subject !== 'original' && in_array($doc->status, ['draft', 'returned', 'rejected', 'approved'], true), 409, 'فقط پیش‌نویس ارجاعیِ خارج از گردش یا نسخهٔ ارسال‌نشده قابل انصراف است.');
            $dispatch = $doc->taxDispatch()->lockForUpdate()->first();
            abort_if($dispatch && ! in_array($dispatch->status, ['prepared', 'rejected', 'tax_timeout'], true), 409, 'نتیجهٔ ارسال باید تعیین شود؛ انصراف محلی جایگزین ابطال مالیاتی نیست.');
            if ($dispatch) {
                $dispatch->update(['status' => 'withdrawn', 'next_inquiry_at' => null]);
            }
            $doc->update(['status' => 'withdrawn', 'revision' => $doc->revision + 1]);
            $this->event($doc, $actor, 'reference_withdrawn', $reason);

            return $doc;
        });
    }
}
