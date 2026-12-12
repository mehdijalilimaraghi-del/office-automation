<?php

namespace App\Modules\Sales\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Sales\Models\Activity;
use App\Modules\Sales\Models\Opportunity;
use App\Modules\Sales\Models\SalesDocument;
use App\Modules\Sales\Models\TaxDispatch;
use App\Modules\Sales\Services\SalesAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

final class SalesReportController extends Controller
{
    public function __invoke(Request $r, SalesAccess $access)
    {
        abort_unless($access->staff($r->user()), 403);
        $filter = $r->validate(['from' => 'nullable|date_format:Y-m-d', 'to' => 'nullable|date_format:Y-m-d']);
        if (! empty($filter['from']) && ! empty($filter['to']) && $filter['from'] > $filter['to']) {
            throw ValidationException::withMessages(['to' => 'پایان بازه نباید قبل از شروع باشد.']);
        }
        $ids = $access->customers($r->user())->select('id');
        $documents = $this->range(SalesDocument::whereIn('customer_id', $ids), $filter);
        $grouped = (clone $documents)->select('kind', 'status', 'invoice_subject')->selectRaw('COUNT(*) as count, SUM(CAST(total_rial AS DECIMAL(38,0))) as amount')->groupBy('kind', 'status', 'invoice_subject')->get()->map(fn ($row) => ['invoice_subject' => $row->invoice_subject, 'kind' => $row->kind, 'status' => $row->status, 'count' => (int) $row->count, 'amount' => (string) $row->amount]);
        $opportunities = $this->range(Opportunity::whereIn('customer_id', $ids), $filter)->select('stage')->selectRaw('COUNT(*) as count, SUM(CAST(estimated_rial AS DECIMAL(38,0))) as amount')->groupBy('stage')->get()->map(fn ($row) => ['stage' => $row->stage, 'count' => (int) $row->count, 'amount' => (string) $row->amount]);
        $tax = TaxDispatch::whereIn('document_id', (clone $documents)->select('id'))->select('status')->selectRaw('COUNT(*) as count')->groupBy('status')->get()->map(fn ($row) => ['status' => $row->status, 'count' => (int) $row->count]);

        return Inertia::render('Sales/Reports', ['filters' => $filter, 'customers' => $this->range($access->customers($r->user()), $filter)->count(), 'activities' => $this->range(Activity::whereIn('customer_id', $ids), $filter)->count(), 'documents' => $grouped, 'opportunities' => $opportunities, 'tax' => $tax, 'currency' => $access->configuration()['currency']]);
    }

    private function range(Builder $query, array $filter): Builder
    {
        return $query->when($filter['from'] ?? null, fn ($q, $date) => $q->whereDate('created_at', '>=', $date))->when($filter['to'] ?? null, fn ($q, $date) => $q->whereDate('created_at', '<=', $date));
    }
}
