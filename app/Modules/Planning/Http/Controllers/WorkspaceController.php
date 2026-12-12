<?php

namespace App\Modules\Planning\Http\Controllers;

use App\Core\Audit\Models\AuditLog;
use App\Core\Audit\Services\AuditService;
use App\Http\Controllers\Controller;
use App\Modules\Cartable\Services\CartableService;
use App\Modules\Documents\Models\Document;
use App\Modules\Planning\Models\TaskRecurrence;
use App\Modules\Planning\Services\MeetingAccess;
use App\Modules\Planning\Services\TaskPlanning;
use App\Modules\Tasks\Models\Task;
use App\Modules\Tasks\Models\TaskDependency;
use App\Modules\Tasks\Services\TaskAccessService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;

final class WorkspaceController extends Controller
{
    private function guard(Request $r): void
    {
        abort_unless($r->user()->isActive(), 403);
        abort_unless(app(MeetingAccess::class)->ready() && Schema::hasTable('planning_recurrences'), 503, 'ساختار برنامه‌ریزی به‌روز نشده است.');
    }

    public function index(Request $r)
    {
        $this->guard($r);
        $u = $r->user();
        $cartable = app(CartableService::class)->for($u);
        $docs = Document::where('created_by', $u->id)->where('is_active', true)->latest('id')->limit(50)->get()->filter(fn ($d) => Gate::forUser($u)->allows('view', $d))->take(10)->map(fn ($d) => $d->only(['id', 'title', 'archive_kind']));
        $meetings = app(MeetingAccess::class)->visible($u)->where('status', 'scheduled')->where('ends_at', '>=', now('UTC'))->where('starts_at', '<=', now('UTC')->addDays(7))->orderBy('starts_at')->limit(10)->get(['id', 'title', 'starts_at', 'ends_at', 'status']);

        return Inertia::render('Planning/Workspace', ['cartable' => $cartable, 'documents' => $docs->values(), 'meetings' => $meetings, 'activity' => AuditLog::where('actor_id', $u->id)->latest('id')->limit(12)->get(['id', 'event', 'created_at'])]);
    }

    public function tasks(Request $r)
    {
        $this->guard($r);
        $u = $r->user();
        $v = $r->validate(['view' => 'nullable|in:board,calendar,gantt', 'q' => 'nullable|string|max:150', 'mine' => 'nullable|boolean']);
        $q = app(TaskAccessService::class)->applyScope(Task::query()->where('is_active', true), $u, 'tasks.view')->when($v['q'] ?? null, fn ($q, $term) => $q->where('title', 'like', '%'.str_replace(['[', '%', '_'], ['[[]', '[%]', '[_]'], $term).'%'))->when($v['mine'] ?? false, fn ($q) => $q->where('assignee_id', $u->id));
        $rows = $q->with('assignee:id,name')->orderBy('due_date')->orderBy('id')->limit(201)->get(['id', 'title', 'status', 'start_date', 'due_date', 'assignee_id', 'priority', 'created_by', 'department_id', 'project_id', 'section_id', 'review_status', 'review_required', 'is_active']);
        $rows->each(function ($task) use ($u) {
            $task->setAttribute('can_update', Gate::forUser($u)->allows('update', $task));
            $task->setAttribute('can_repeat', Gate::forUser($u)->allows('create', [Task::class, $task->project_id]));
        });
        $ids = $rows->take(200)->pluck('id');

        return Inertia::render('Planning/Tasks', ['tasks' => $rows->take(200)->values(), 'truncated' => $rows->count() > 200, 'filters' => $v, 'dependencies' => TaskDependency::whereIn('predecessor_task_id', $ids)->whereIn('successor_task_id', $ids)->get(['predecessor_task_id', 'successor_task_id', 'type']), 'hierarchy' => DB::table('planning_subtasks')->whereIn('parent_id', $ids)->whereIn('child_id', $ids)->get(['id', 'parent_id', 'child_id']), 'recurrences' => TaskRecurrence::where('owner_id', $u->id)->with('template')->latest('id')->limit(50)->get()->map(function ($schedule) use ($u) {
            $array = $schedule->toArray();
            unset($array['template']);
            $array['template_title'] = $schedule->template && Gate::forUser($u)->allows('view', $schedule->template) ? $schedule->template->title : 'الگوی دستورکار';

            return $array;
        })]);
    }

    public function hierarchy(Request $r, TaskPlanning $planning)
    {
        $this->guard($r);
        $v = $r->validate(['parent_id' => 'required|integer|exists:tasks,id', 'child_id' => 'required|integer|exists:tasks,id', 'remove' => 'nullable|boolean']);
        $parent = Task::findOrFail($v['parent_id']);
        $child = Task::findOrFail($v['child_id']);
        if ($v['remove'] ?? false) {
            DB::transaction(function () use ($r, $parent, $child) {
                DB::table('planning_controls')->where('id', 1)->lockForUpdate()->first();
                foreach (Task::whereIn('id', [$parent->id, $child->id])->orderBy('id')->lockForUpdate()->get() as $task) {
                    Gate::forUser($r->user())->authorize('update', $task);
                }DB::table('planning_subtasks')->where('parent_id', $parent->id)->where('child_id', $child->id)->delete();
                app(AuditService::class)->record('planning.subtask.unlinked', $parent, null, ['child_id' => $child->id]);
            });
        } else {
            $planning->hierarchy($r->user(), $parent, $child);
        }

        return back()->with('success', 'ساختار زیرکار ذخیره شد.');
    }

    public function recur(Request $r, TaskPlanning $planning)
    {
        $this->guard($r);
        $v = $r->validate(['task_id' => 'required|integer|exists:tasks,id', 'request_key' => 'required|uuid', 'cadence' => 'required|in:daily,weekly,monthly', 'next_at' => 'required|date_format:Y-m-d\TH:i:s', 'until_date' => 'nullable|date_format:Y-m-d']);
        $planning->recur($r->user(), Task::findOrFail($v['task_id']), $v);

        return back()->with('success', 'برنامهٔ تکرار ثبت شد.');
    }

    public function changeRecurrence(Request $r, TaskRecurrence $recurrence)
    {
        $this->guard($r);
        abort_unless($recurrence->owner_id === $r->user()->id, 403);
        $v = $r->validate(['revision' => 'required|integer|min:1', 'is_active' => 'required|boolean', 'next_at' => 'required_if:is_active,true|nullable|date_format:Y-m-d\TH:i:s']);
        DB::transaction(function () use ($r, $recurrence, $v) {
            $s = TaskRecurrence::whereKey($recurrence->id)->lockForUpdate()->firstOrFail();
            abort_if($s->revision !== (int) $v['revision'], 409);
            $change = ['is_active' => $v['is_active'], 'revision' => $s->revision + 1, 'paused_reason' => $v['is_active'] ? null : 'owner_paused'];
            if ($v['is_active']) {
                $t = $s->template;
                abort_unless($t && $t->is_active && Gate::forUser($r->user())->allows('view', $t) && Gate::forUser($r->user())->allows('create', [Task::class, $t->project_id]), 403);
                $at = CarbonImmutable::createFromFormat('Y-m-d\TH:i:s', $v['next_at'], 'Asia/Tehran')->utc();
                abort_if($at->isPast() || $at->isAfter(now()->addYears(2)), 422, 'زمان بعدی باید در آینده باشد.');
                abort_if($s->until_date && $at->setTimezone('Asia/Tehran')->format('Y-m-d') > $s->until_date, 422, 'پایان برنامه گذشته است.');
                $change['next_at'] = $at;
            }$s->update($change);
            app(AuditService::class)->record('planning.recurrence.changed', $s, null, ['is_active' => $s->is_active]);
        });

        return back()->with('success', 'وضعیت تکرار ذخیره شد.');
    }
}
