<?php

namespace App\Modules\Intelligence\Http\Controllers;

use App\Core\Departments\Models\Department;
use App\Http\Controllers\Controller;
use App\Modules\Intelligence\Models\AutomationEvent;
use App\Modules\Intelligence\Models\AutomationRule;
use App\Modules\Intelligence\Models\AutomationRun;
use App\Modules\Intelligence\Models\IntegrationProvider;
use App\Modules\Intelligence\Models\SlaCase;
use App\Modules\Intelligence\Models\SlaPolicy;
use App\Modules\Intelligence\Services\AutomationEvents;
use App\Modules\Intelligence\Services\AutomationRules;
use App\Modules\Intelligence\Services\SlaService;
use App\Modules\Intelligence\Services\SourceCatalog;
use App\Modules\Tasks\Models\Task;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

final class PoliciesController extends Controller
{
    private function guard(Request $r, bool $write = false): void
    {
        app(ReportsController::class)->guard($r);
        if ($write) {
            abort_unless(app(SourceCatalog::class)->canConfigure($r->user()), 403);
        }
    }

    private function options(): array
    {
        $catalog = app(SourceCatalog::class);
        $sources = [];
        foreach (['task', 'letter', 'request', 'sales_document'] as $type) {
            $sources[] = ['type' => $type, 'label' => SourceCatalog::LABELS[$type], 'bases' => $catalog->definition($type)[4], 'statuses' => $catalog->openStatuses($type)];
        }

        return $sources;
    }

    public function sla(Request $r, SourceCatalog $catalog)
    {
        $this->guard($r);
        $filters = $r->validate(['policy_id' => 'nullable|integer|min:1', 'status' => 'nullable|in:active,all,open,overdue,escalated,resolved,superseded,suspended']);
        $filters['status'] = $filters['status'] ?? 'active';
        $ids = SlaPolicy::where('owner_id', $r->user()->id)->select('id');
        $cases = SlaCase::whereIn('policy_id', $ids)->when($filters['policy_id'] ?? null, fn ($q, $id) => $q->where('policy_id', $id))->when($filters['status'] === 'active', fn ($q) => $q->whereIn('status', ['open', 'overdue', 'escalated', 'suspended']))->when(! in_array($filters['status'], ['active', 'all'], true), fn ($q) => $q->where('status', $filters['status']))->orderBy('due_at')->paginate(25)->withQueryString();
        $cases->through(function ($case) use ($r, $catalog) {
            $allowed = $catalog->view($r->user(), $case->source_type, $case->source_id);
            $source = $allowed ? $catalog->find($case->source_type, $case->source_id) : null;

            return ['id' => $case->id, 'policy_id' => $case->policy_id, 'status' => $case->status, 'due_at' => $case->due_at, 'warned_at' => $case->warned_at, 'escalated_at' => $case->escalated_at, 'error_code' => $case->error_code, 'title' => $source ? $catalog->title($case->source_type, $source) : 'دسترسی به مورد تغییر کرده است', 'url' => $source ? $catalog->url($case->source_type, $source) : null];
        });

        return Inertia::render('Intelligence/Sla', ['policies' => SlaPolicy::where('owner_id', $r->user()->id)->orderBy('name')->get(), 'cases' => $cases, 'filters' => $filters, 'sources' => $this->options(), 'departments' => Department::where('is_active', true)->orderBy('name')->get(['id', 'name']), 'canManage' => $catalog->canConfigure($r->user())]);
    }

    public function saveSla(Request $r, SlaService $service, ?SlaPolicy $policy = null)
    {
        $this->guard($r, true);
        $v = $r->validate(['revision' => ($policy ? 'required' : 'nullable').'|integer|min:1', 'name' => 'required|string|max:150', 'source_type' => 'required|in:task,letter,request,sales_document', 'statuses' => 'required|array|min:1|max:30', 'statuses.*' => 'required|string|max:80|distinct', 'basis' => 'required|string|max:40', 'duration_minutes' => 'required|integer|between:1,525600', 'escalation_minutes' => 'required|integer|between:0,525600', 'warning_recipient' => 'required|in:owner,manager,current_approver', 'escalation_recipient' => 'required|in:owner,manager,current_approver', 'department_id' => 'nullable|integer|exists:departments,id', 'is_active' => 'required|boolean']);
        $service->save($r->user(), $v, $policy);

        return back()->with('success', 'سیاست زمان پاسخ ذخیره شد.');
    }

    public function rules(Request $r, SourceCatalog $catalog)
    {
        $this->guard($r);
        $rules = AutomationRule::where('owner_id', $r->user()->id)->orderBy('name')->get()->map(function ($rule) use ($r) {
            $out = $rule->toArray();
            $out['configuration'] = collect($rule->configuration)->except('snapshot')->all();
            $template = isset($rule->configuration['template_task_id']) ? Task::find($rule->configuration['template_task_id']) : null;
            $out['template_name'] = $template && Gate::forUser($r->user())->allows('view', $template) ? $template->title : null;

            return $out;
        });
        $filters = $r->validate(['rule_id' => 'nullable|integer|min:1', 'status' => 'nullable|in:all,pending,retry,completed,cancelled,failed']);
        $runs = AutomationRun::when($filters['rule_id'] ?? null, fn ($q, $id) => $q->where('rule_id', $id))->when(($filters['status'] ?? 'all') !== 'all', fn ($q) => $q->where('status', $filters['status']))->whereIn('rule_id', AutomationRule::where('owner_id', $r->user()->id)->select('id'))->latest('id')->paginate(25)->withQueryString();
        $runs->through(function ($run) use ($r, $catalog) {
            $out = $run->toArray();
            $event = AutomationEvent::find($run->event_id);
            $source = $event && $catalog->view($r->user(), $event->source_type, $event->source_id) ? $catalog->find($event->source_type, $event->source_id) : null;
            $out['event_name'] = $event?->name;
            $out['source_title'] = $source ? $catalog->title($event->source_type, $source) : 'دسترسی به مورد تغییر کرده است';
            $out['source_url'] = $source ? $catalog->url($event->source_type, $source) : null;
            $task = $run->output_type === 'task' ? Task::find($run->output_id) : null;
            $out['output_url'] = $task && Gate::forUser($r->user())->allows('view', $task) ? route('tasks.show', $task, false) : null;

            return $out;
        });

        return Inertia::render('Intelligence/Rules', ['rules' => $rules, 'runs' => $runs, 'filters' => $filters, 'events' => AutomationEvents::EVENTS + ['sla.exceeded' => null], 'sources' => $this->options(), 'departments' => Department::where('is_active', true)->get(['id', 'name']), 'canManage' => $catalog->canConfigure($r->user()), 'providers' => $r->user()->hasPermission('settings.manage') ? IntegrationProvider::where('owner_id', $r->user()->id)->where('is_active', true)->whereIn('driver', ['webhook', 'sms', 'storage', 'email'])->get(['id', 'name']) : [], 'canIntegrate' => $r->user()->hasPermission('settings.manage')]);
    }

    public function saveRule(Request $r, AutomationRules $service, ?AutomationRule $rule = null)
    {
        $this->guard($r, true);
        $v = $r->validate(['revision' => ($rule ? 'required' : 'nullable').'|integer|min:1', 'name' => 'required|string|max:150', 'event_name' => 'required|in:task.completed,letter.registered,request.approved,sales_document.approved,sla.exceeded', 'source_type' => 'required|in:task,letter,request,sales_document', 'action' => 'required|in:notify,create_task,integration', 'configuration' => 'present|array', 'configuration.recipient' => 'nullable|in:owner,manager,current_approver', 'configuration.template_task_id' => 'nullable|integer|exists:tasks,id', 'configuration.provider_id' => 'nullable|integer|min:1', 'department_id' => 'nullable|integer|exists:departments,id', 'is_active' => 'required|boolean']);
        $service->save($r->user(), $v, $rule);

        return back()->with('success', 'قاعدهٔ خودکارسازی ذخیره شد؛ فقط رویدادهای بعدی را اجرا می‌کند.');
    }

    public function templates(Request $r, SourceCatalog $catalog)
    {
        $this->guard($r, true);
        $v = $r->validate(['q' => 'required|string|min:2|max:100']);
        $like = '%'.str_replace(['[', '%', '_'], ['[[]', '[%]', '[_]'], $v['q']).'%';
        $rows = $catalog->query($r->user(), 'task')->where('title', 'like', $like)->latest('id')->limit(100)->get()->filter(fn ($task) => Gate::forUser($r->user())->allows('create', [Task::class, $task->project_id]))->take(20)->map(fn ($task) => ['id' => $task->id, 'title' => $task->title])->values();

        return response()->json(['templates' => $rows])->header('Cache-Control', 'private, no-store');
    }

    public function retry(Request $r, AutomationRun $run, AutomationRules $service)
    {
        $this->guard($r, true);
        $service->retry($r->user(), $run);

        return back()->with('success', 'تلاش مجدد در صف قرار گرفت.');
    }
}
