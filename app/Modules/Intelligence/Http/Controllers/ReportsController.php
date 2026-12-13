<?php

namespace App\Modules\Intelligence\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Intelligence\Models\SlaCase;
use App\Modules\Intelligence\Models\SlaPolicy;
use App\Modules\Intelligence\Services\OperationalReports;
use App\Modules\Intelligence\Services\SourceCatalog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;

final class ReportsController extends Controller
{
    public function guard(Request $r): void
    {
        abort_unless($r->user()->isActive(), 403);
        abort_unless(Schema::hasTable('intelligence_settings'), 503, 'ساختار گزارش و خودکارسازی هنوز به‌روز نشده است.');
    }

    public function index(Request $r, OperationalReports $reports)
    {
        $this->guard($r);
        $v = $r->validate(['from' => 'nullable|date_format:Y-m-d', 'to' => 'nullable|date_format:Y-m-d']);
        $data = $reports->generate($r->user(), $v);
        $data['canConfigure'] = app(SourceCatalog::class)->canConfigure($r->user());
        $data['sla'] = SlaCase::whereIn('policy_id', SlaPolicy::where('owner_id', $r->user()->id)->select('id'))->select('status')->selectRaw('COUNT(*) as total')->groupBy('status')->get()->map(fn ($row) => ['status' => $row->status, 'total' => (int) $row->total]);

        return Inertia::render('Intelligence/Reports', $data);
    }

    public function export(Request $r, OperationalReports $reports, SourceCatalog $catalog)
    {
        $this->guard($r);
        $v = $r->validate(['source' => 'required|in:task,letter,request,sales_document,call', 'from' => 'required|date_format:Y-m-d', 'to' => 'required|date_format:Y-m-d']);
        [$from,$to] = $reports->window($v);
        $query = $catalog->range($catalog->query($r->user(), $v['source']), $v['source'], $from, $to);
        abort_if((clone $query)->count() > 10000, 422, 'برای خروجی بیش از ۱۰هزار مورد، بازه را محدودتر کنید.');

        return response()->streamDownload(function () use ($query, $catalog, $v) {
            $out = fopen('php://output', 'wb');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['شناسه', 'عنوان', 'وضعیت', 'زمان تهران'], ',', '"', '');
            $field = $catalog->definition($v['source'])[2];
            $time = $catalog->definition($v['source'])[3];
            foreach ($query->lazyById(500) as $source) {
                $title = $catalog->title($v['source'], $source);
                if (preg_match('/\A[=+@\-\s]/u', $title)) {
                    $title = "'".$title;
                }fputcsv($out, [$source->id, $title, $source->$field, $catalog->date($v['source'], $source, $time)?->setTimezone('Asia/Tehran')->format('Y-m-d H:i:s')], ',', '"', '');
            }fclose($out);
        }, 'operations-'.$v['source'].'-'.$from->format('Ymd').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }
}
