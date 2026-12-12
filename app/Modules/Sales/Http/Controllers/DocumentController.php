<?php

namespace App\Modules\Sales\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Sales\Models\CatalogItem;
use App\Modules\Sales\Models\SalesDocument;
use App\Modules\Sales\Services\InvoiceReferenceService;
use App\Modules\Sales\Services\SalesAccess;
use App\Modules\Sales\Services\SalesCalculator;
use App\Modules\Sales\Services\SalesDocumentService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class DocumentController extends Controller
{
    public function __construct(private SalesAccess $access, private SalesDocumentService $service) {}

    public function index(Request $r)
    {
        abort_unless($this->access->staff($r->user()), 403);
        $kind = $r->validate(['kind' => 'nullable|in:quotation,invoice,order'])['kind'] ?? 'quotation';

        return Inertia::render('Sales/Documents', ['kind' => $kind, 'documents' => SalesDocument::whereIn('customer_id', $this->access->customers($r->user())->select('id'))->where('kind', $kind)->latest('id')->paginate(25)->withQueryString()]);
    }

    public function form(Request $r, ?SalesDocument $document = null)
    {
        abort_unless($this->access->staff($r->user()), 403);
        if ($document) {
            abort_unless($this->access->document($r->user(), $document), 403);
            abort_unless(in_array($document->status, ['draft', 'returned'], true), 409);
        }$kind = $document?->kind ?? $r->validate(['kind' => 'nullable|in:quotation,invoice'])['kind'] ?? 'quotation';

        return Inertia::render('Sales/DocumentForm', ['document' => $document, 'kind' => $kind, 'customers' => $this->access->customers($r->user())->where('is_active', true)->orderBy('name')->get(['id', 'name']), 'catalog' => CatalogItem::where('is_active', true)->orderBy('name')->get(), 'settings' => $document && $document->invoice_subject !== 'original' ? array_replace($this->access->configuration(), ['currency' => $document->currency]) : $this->access->configuration()]);
    }

    public function save(Request $r, ?SalesDocument $document = null)
    {
        $data = $r->validate(['kind' => 'required|in:quotation,invoice', 'customer_id' => 'required|integer|exists:sales_customers,id', 'subject' => 'required|string|max:255', 'terms' => 'nullable|string|max:10000', 'valid_until' => 'nullable|date', 'revision' => 'required|integer|min:1', 'tax_configuration' => 'nullable|array:invoice_type,buyer_type,settlement,cash_rial', 'tax_configuration.invoice_type' => 'nullable|integer|in:1,2', 'tax_configuration.buyer_type' => 'nullable|integer|in:1,2,3,4', 'tax_configuration.settlement' => 'nullable|integer|in:1,2,3', 'tax_configuration.cash_rial' => 'nullable|regex:/^[0-9]{1,17}$/', 'lines.*.tax_service_id' => 'nullable|regex:/^[0-9]{13}$/', 'lines.*.tax_unit_code' => 'nullable|regex:/^[0-9]{1,8}$/', 'lines' => 'required|array|min:1|max:200', 'lines.*.reference_line' => 'nullable|integer|min:0|max:199', 'lines.*.catalog_item_id' => 'nullable|integer|exists:sales_catalog_items,id', 'lines.*.description' => 'required|string|max:1000', 'lines.*.kind' => 'required|in:goods,service', 'lines.*.unit' => 'required|string|max:40', 'lines.*.quantity' => 'required|regex:/^[0-9]{1,4}(\.[0-9]{1,3})?$/', 'lines.*.unit_price' => 'required|regex:/^[0-9]{1,12}(\.[0-9])?$/', 'lines.*.discount_bps' => 'required|integer|min:0|max:10000', 'lines.*.tax_bps' => 'required|integer|min:0|max:10000']);
        $saved = $this->service->save($data, $r->user(), $document);

        return to_route('sales.documents.show', $saved)->with('success', 'پیش‌نویس سند ذخیره شد.');
    }

    public function show(Request $r, SalesDocument $document)
    {
        abort_unless($this->access->document($r->user(), $document), 403);

        $editable = $this->access->customer($r->user(), $document->customer);
        $reference = $document->reference_document_id ? $document->reference()->with('taxDispatch:id,document_id,tax_id,status')->first() : null;

        return Inertia::render('Sales/DocumentShow', ['document' => $document->load(['events.actor:id,name', 'source:id,kind,subject', 'taxDispatch']), 'canEdit' => $editable, 'canApprove' => $this->access->pending($r->user())->whereKey($document->id)->exists(), 'print' => $r->boolean('print'),
            'fiscalEffect' => $document->kind === 'invoice' ? app(InvoiceReferenceService::class)->effect($document) : null,
            'referenceSummary' => $reference ? ['id' => $reference->id, 'subject' => $reference->subject, 'tax_id' => $reference->taxDispatch?->tax_id, 'canView' => $this->access->document($r->user(), $reference)] : null,
            'referenceOptions' => $editable && $document->kind === 'invoice' && $document->invoice_subject !== 'cancellation' && $document->taxDispatch?->status === 'registered' ? app(InvoiceReferenceService::class)->options($document) : null,
            'referenceHistory' => $document->references()->with('taxDispatch:id,document_id,status')->latest('id')->limit(25)->get()->filter(fn ($child) => $this->access->document($r->user(), $child))->map(fn ($child) => ['id' => $child->id, 'subject' => $child->subject, 'invoice_subject' => $child->invoice_subject, 'status' => $child->status, 'registered' => $child->taxDispatch?->status === 'registered'])->values(),
            'canWithdrawReference' => $editable && $document->invoice_subject !== 'original' && in_array($document->status, ['draft', 'returned', 'rejected', 'approved'], true) && (! $document->taxDispatch || in_array($document->taxDispatch->status, ['prepared', 'rejected', 'tax_timeout'], true)),
        ]);
    }

    public function submit(Request $r, SalesDocument $document)
    {
        $d = $r->validate(['revision' => 'required|integer|min:1']);
        $this->service->submit($document, $r->user(), $d['revision']);

        return back()->with('success', 'سند برای تأیید ارسال شد.');
    }

    public function decide(Request $r, SalesDocument $document)
    {
        $d = $r->validate(['revision' => 'required|integer|min:1', 'decision' => 'required|in:approve,return,reject', 'note' => 'nullable|string|max:4000']);
        $this->service->decide($document, $r->user(), $d['revision'], $d['decision'], $d['note'] ?? null);

        return back()->with('success', 'تصمیم شما ثبت شد.');
    }

    public function accept(Request $r, SalesDocument $document)
    {
        $d = $r->validate(['revision' => 'required|integer|min:1', 'note' => 'required|string|max:4000']);
        DB::transaction(function () use ($r, $document, $d) {
            $doc = SalesDocument::lockForUpdate()->findOrFail($document->id);
            abort_unless($this->access->customer($r->user(), $doc->customer), 403);
            $this->service->revision($doc, $d);
            abort_unless($doc->kind === 'quotation' && $doc->status === 'approved', 409);
            abort_if($doc->valid_until && $doc->valid_until->endOfDay()->isPast(), 422, 'اعتبار پیش‌فاکتور پایان یافته است؛ نسخهٔ جدید صادر کنید.');
            $doc->update(['status' => 'accepted', 'revision' => $doc->revision + 1]);
            $this->service->event($doc, $r->user(), 'customer_accepted', $d['note']);
        });

        return back()->with('success', 'تأیید مشتری ثبت شد.');
    }

    public function convert(Request $r, SalesDocument $document)
    {
        $data = $r->validate(['revision' => 'required|integer|min:1', 'kind' => 'required|in:quotation,order,invoice']);
        $new = $this->service->convert($document, $r->user(), $data['revision'], $data['kind']);

        return to_route('sales.documents.show', $new)->with('success', 'سند مرتبط ایجاد شد.');
    }

    public function referenceInvoice(Request $r, SalesDocument $document)
    {
        $data = $r->validate(['revision' => 'required|integer|min:1', 'invoice_subject' => 'required|in:correction,cancellation,return', 'reason' => 'required|string|max:4000']);
        $new = $this->service->referenceInvoice($document, $r->user(), (int) $data['revision'], $data['invoice_subject'], $data['reason']);

        return to_route('sales.documents.edit', $new)->with('success', 'پیش‌نویس ارجاعی ایجاد شد؛ پس از بررسی، آن را برای تأیید داخلی ارسال کنید.');
    }

    public function withdrawReference(Request $r, SalesDocument $document)
    {
        $data = $r->validate(['revision' => 'required|integer|min:1', 'reason' => 'required|string|max:4000']);
        $this->service->withdrawReference($document, $r->user(), (int) $data['revision'], $data['reason']);

        return back()->with('success', 'انصراف از نسخهٔ ارسال‌نشده ثبت شد؛ هیچ صورتحساب مالیاتی ابطال نشد.');
    }

    public function catalog(Request $r)
    {
        abort_unless($this->access->staff($r->user()), 403);

        return Inertia::render('Sales/Catalog', ['items' => CatalogItem::orderBy('name')->paginate(25), 'currency' => $this->access->configuration()['currency']]);
    }

    public function catalogSave(Request $r, ?CatalogItem $item = null)
    {
        abort_unless($this->access->staff($r->user()), 403);
        $d = $r->validate(['code' => ['required', 'string', 'max:60', Rule::unique('sales_catalog_items')->ignore($item?->id)], 'name' => 'required|string|max:255', 'kind' => 'required|in:goods,service', 'unit' => 'required|string|max:40', 'tax_service_id' => 'nullable|regex:/^[0-9]{13}$/', 'tax_unit_code' => 'nullable|regex:/^[0-9]{1,8}$/', 'price' => 'required|regex:/^[0-9]{1,12}(\.[0-9])?$/', 'is_active' => 'required|boolean']);
        $d['price_rial'] = app(SalesCalculator::class)->money($d['price'], $this->access->configuration()['currency']);
        unset($d['price']);
        if ($item) {
            $item->update($d);
        } else {
            CatalogItem::create($d);
        }

        return back()->with('success', 'کالا یا خدمت ذخیره شد.');
    }
}
