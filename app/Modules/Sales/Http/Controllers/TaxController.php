<?php

namespace App\Modules\Sales\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Sales\Models\SalesDocument;
use App\Modules\Sales\Models\TaxDispatch;
use App\Modules\Sales\Services\InvoiceReferenceService;
use App\Modules\Sales\Services\SalesAccess;
use App\Modules\Sales\Tax\TaxAccess;
use App\Modules\Sales\Tax\TaxOutbox;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;

final class TaxController extends Controller
{
    public function index(Request $r, TaxAccess $access)
    {
        abort_unless(app(SalesAccess::class)->admin($r->user()) || $access->allowed($r->user(), 'inquire'), 403);
        abort_unless(Schema::hasTable('sales_tax_dispatches'), 503, 'به‌روزرسانی ساختار ارسال مالیاتی اجرا نشده است.');
        $filter = $r->validate(['status' => 'nullable|in:not_sent,prepared,sending,pending,uncertain,registered,rejected,not_found,tax_timeout,withdrawn', 'search' => 'nullable|string|max:100']);
        $query = SalesDocument::where('kind', 'invoice')->where(fn ($q) => $q->where('status', 'approved')->orWhereHas('taxDispatch'))->with('taxDispatch');
        if (($filter['status'] ?? '') === 'not_sent') {
            $query->whereDoesntHave('taxDispatch');
        } elseif (! empty($filter['status'])) {
            $query->whereHas('taxDispatch', fn ($q) => $q->where('status', $filter['status']));
        }
        if ($search = trim($filter['search'] ?? '')) {
            $pattern = '%'.str_replace(['%', '_', '['], ['[%]', '[_]', '[[]'], $search).'%';
            $query->where(fn ($q) => $q->where('subject', 'like', $pattern)->orWhereHas('taxDispatch', fn ($q) => $q->where('tax_id', 'like', $pattern)->orWhere('reference_number', 'like', $pattern)));
        }

        $documents = $query->latest('id')->paginate(25)->withQueryString()->through(function ($doc) {
            $doc->setAttribute('fiscal_effect', app(InvoiceReferenceService::class)->effect($doc));

            return $doc;
        });

        return Inertia::render('Sales/TaxInvoices', ['documents' => $documents, 'filters' => $filter, 'staff' => app(SalesAccess::class)->staff($r->user()), 'notice' => $r->session()->get('tax_notice'), 'canSend' => $access->allowed($r->user(), 'send'), 'canInquire' => $access->allowed($r->user(), 'inquire')]);
    }

    public function send(Request $r, SalesDocument $document, TaxOutbox $outbox)
    {
        $data = $r->validate(['revision' => 'required|integer|min:1', 'confirm' => 'accepted']);
        $dispatch = $outbox->prepare($document, $r->user(), (int) $data['revision']);
        $dispatch = $outbox->send($dispatch, $r->user());

        return back()->with('tax_notice', ['level' => $dispatch->status === 'pending' ? 'success' : 'warning', 'message' => match ($dispatch->status) {
            'pending' => 'درخواست ارسال شد و در انتظار نتیجهٔ مالیاتی است.','prepared' => 'ارسال انجام نشد؛ اتصال و تنظیمات امضا را بررسی کنید.','uncertain' => 'نتیجهٔ ارسال نامشخص است؛ فقط استعلام انجام دهید و فاکتور را دوباره ارسال نکنید.',default => 'وضعیت درخواست به‌روزرسانی شد.'
        }]);
    }

    public function inquire(Request $r, TaxDispatch $dispatch, TaxOutbox $outbox)
    {
        $before = $dispatch->inquiry_attempts;
        $row = $outbox->inquire($dispatch, $r->user());
        $message = $row->inquiry_attempts === $before ? 'استعلام زودتر از ده ثانیه یا هم‌زمان با استعلام فعال انجام نمی‌شود.' : ($row->error_code ? 'پاسخ قطعی استعلام دریافت نشد؛ وضعیت قبلی حفظ شد.' : 'وضعیت درخواست بررسی شد.');

        return back()->with('tax_notice', ['level' => $row->error_code ? 'warning' : 'success', 'message' => $message]);
    }
}
