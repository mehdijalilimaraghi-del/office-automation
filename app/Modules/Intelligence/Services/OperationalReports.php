<?php

namespace App\Modules\Intelligence\Services;

use App\Core\Departments\Models\Department;
use App\Models\User;
use App\Modules\Operations\Services\AssetService;
use App\Modules\Operations\Services\OperationsAccess;
use App\Modules\Sales\Models\Opportunity;
use App\Modules\Sales\Services\SalesAccess;
use App\Modules\Workflows\Models\WorkflowInstanceStep;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class OperationalReports
{
    public function window(array $v): array
    {
        $from = CarbonImmutable::parse($v['from'] ?? now('Asia/Tehran')->subDays(29)->toDateString(), 'Asia/Tehran')->startOfDay();
        $to = CarbonImmutable::parse($v['to'] ?? now('Asia/Tehran')->toDateString(), 'Asia/Tehran')->startOfDay();
        if ($to < $from || $from->diffInDays($to, true) > 366) {
            throw ValidationException::withMessages(['to' => 'بازه باید معتبر و حداکثر ۳۶۶ روز باشد.']);
        }

        return [$from, $to];
    }

    public function generate(User $u, array $v): array
    {
        [$from,$to] = $this->window($v);
        $catalog = app(SourceCatalog::class);
        $groups = [];
        foreach (SourceCatalog::TYPES as $type) {
            $q = $catalog->range($catalog->query($u, $type), $type, $from, $to);
            $table = $q->getModel()->getTable();
            [,,$status,$time] = $catalog->definition($type);
            $statuses = (clone $q)->select($table.'.'.$status.' as state')->selectRaw('COUNT(*) as total')->groupBy($table.'.'.$status)->get()->map(fn ($row) => ['status' => $row->state ?? 'unspecified', 'total' => (int) $row->total]);
            $zone = $catalog->timezone($type);
            if (! in_array($zone, ['UTC', 'Asia/Tehran'], true)) {
                throw new \RuntimeException('Reporting storage timezone must be UTC or Asia/Tehran.');
            }$sqlZone = $zone === 'UTC' ? 'UTC' : 'Iran Standard Time';
            $bucket = 'CONVERT(date, '.$table.'.'.$time." AT TIME ZONE '".$sqlZone."' AT TIME ZONE 'Iran Standard Time')";
            $daily = (clone $q)->selectRaw($bucket.' as day, COUNT(*) as total')->groupByRaw($bucket)->orderBy('day')->get()->map(fn ($row) => ['day' => (string) $row->day, 'total' => (int) $row->total]);
            $amount = $type === 'sales_document' ? (string) ((clone $q)->selectRaw('SUM(CAST(total_rial AS DECIMAL(38,0))) as amount')->value('amount') ?? '0') : null;
            $groups[$type] = ['total' => (int) $statuses->sum('total'), 'statuses' => $statuses, 'daily' => $daily, 'amount_rial' => $amount];
        }
        $tasks = $catalog->range($catalog->query($u, 'task'), 'task', $from, $to);
        $performance = (clone $tasks)->select('assignee_id', 'department_id')->selectRaw("COUNT(*) as total, SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed, AVG(CASE WHEN completed_at >= created_at THEN CAST(DATEDIFF_BIG(second,created_at,completed_at) AS FLOAT) END) as average_seconds")->groupBy('assignee_id', 'department_id')->orderByRaw('COUNT(*) DESC')->limit(201)->get();
        $performanceTruncated = $performance->count() > 200;
        $performance = $performance->take(200);
        $people = User::whereIn('id', $performance->pluck('assignee_id')->filter())->pluck('name', 'id');
        $departments = Department::whereIn('id', $performance->pluck('department_id')->filter())->pluck('name', 'id');
        $performance = $performance->map(fn ($row) => ['person' => $people[$row->assignee_id] ?? 'بدون مسئول', 'department' => $departments[$row->department_id] ?? 'بدون واحد', 'total' => (int) $row->total, 'completed' => (int) $row->completed, 'average_hours' => $row->average_seconds !== null ? round((float) $row->average_seconds / 3600, 2) : null]);
        $pending = WorkflowInstanceStep::where('status', 'active')->whereIn('task_id', (clone $tasks)->select('id'))->with('task:id,title,status,review_requested_at,created_at')->orderBy('started_at')->limit(30)->get()->map(fn ($step) => ['id' => $step->id, 'title' => $step->task?->title, 'task_id' => $step->task_id, 'started_at' => $step->started_at, 'waiting_hours' => $step->started_at ? round(CarbonImmutable::parse($step->started_at)->diffInMinutes(now(), true) / 60, 2) : null]);
        $access = app(SalesAccess::class);
        $crm = $access->staff($u) ? Opportunity::whereIn('customer_id', $access->customers($u)->select('id'))->where('created_at', '>=', $from->setTimezone(config('app.timezone'))->format('Y-m-d H:i:s'))->where('created_at', '<', $to->addDay()->setTimezone(config('app.timezone'))->format('Y-m-d H:i:s'))->select('stage')->selectRaw('COUNT(*) as total, SUM(CAST(estimated_rial AS DECIMAL(38,0))) as amount')->groupBy('stage')->get()->map(fn ($row) => ['stage' => $row->stage, 'total' => (int) $row->total, 'amount_rial' => (string) $row->amount]) : [];
        $resources = ['assets' => app(AssetService::class)->visible($u)->select('state')->selectRaw('COUNT(*) as total')->groupBy('state')->get()->map(fn ($row) => ['state' => $row->state, 'total' => (int) $row->total]), 'low_stock' => app(OperationsAccess::class)->staff($u, 'inventory') ? DB::table('inventory_balances as balance')->join('inventory_items as item', 'item.id', '=', 'balance.item_id')->whereColumn('balance.quantity_milli', '<=', 'item.minimum_milli')->count() : null];

        return ['filters' => ['from' => $from->toDateString(), 'to' => $to->toDateString()], 'groups' => $groups, 'performance' => $performance, 'performanceTruncated' => $performanceTruncated, 'bottlenecks' => $pending, 'crm' => $crm, 'resources' => $resources];
    }
}
