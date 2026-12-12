<?php

namespace App\Modules\Planning\Http\Controllers;

use App\Core\Audit\Services\AuditService;
use App\Core\Departments\Models\Department;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Planning\Models\Meeting;
use App\Modules\Planning\Services\CalendarExport;
use App\Modules\Planning\Services\MeetingAccess;
use App\Modules\Planning\Services\MeetingService;
use App\Modules\Tasks\Actions\CreateTaskAction;
use App\Modules\Tasks\Models\Task;
use App\Modules\Tasks\Services\TaskAccessService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

final class MeetingController extends Controller
{
    public function __construct(private MeetingAccess $access, private MeetingService $service) {}

    private function guard(Request $r): void
    {
        abort_unless($r->user()->isActive(), 403);
        abort_unless($this->access->ready(), 503, 'بخش برنامه‌ریزی به به‌روزرسانی ساختار پایگاه داده نیاز دارد.');
    }

    private function range(Request $r): array
    {
        $v = $r->validate(['from' => 'nullable|date_format:Y-m-d', 'to' => 'nullable|date_format:Y-m-d']);
        $from = CarbonImmutable::parse($v['from'] ?? now('Asia/Tehran')->startOfMonth()->format('Y-m-d'), 'Asia/Tehran')->startOfDay();
        $to = isset($v['to']) ? CarbonImmutable::parse($v['to'], 'Asia/Tehran')->endOfDay() : $from->addMonth()->subDay()->endOfDay();
        abort_if($to < $from || $from->diffInDays($to, true) > 62, 422, 'بازهٔ نمایش حداکثر ۶۲ روز است.');

        return [$from->utc(), $to->utc()];
    }

    public function index(Request $r)
    {
        $this->guard($r);
        [$from,$to] = $this->range($r);
        $filters = $r->validate(['q' => 'nullable|string|max:150', 'status' => 'nullable|in:draft,scheduled,completed,cancelled']);
        $q = $this->access->visible($r->user())->where('starts_at', '<=', $to)->where('ends_at', '>=', $from)->when($filters['q'] ?? null, fn ($q, $v) => $q->where('title', 'like', '%'.str_replace(['[', '%', '_'], ['[[]', '[%]', '[_]'], $v).'%'))->when($filters['status'] ?? null, fn ($q, $v) => $q->where('status', $v));
        $calendar = (clone $q)->orderBy('starts_at')->limit(501)->get(['id', 'title', 'starts_at', 'ends_at', 'status', 'organizer_id']);

        return Inertia::render('Planning/Index', ['meetings' => (clone $q)->with('organizer:id,name')->orderBy('starts_at')->paginate(25)->withQueryString(), 'calendar' => $calendar->take(500)->values(), 'calendarTruncated' => $calendar->count() > 500, 'filters' => array_merge($filters, ['from' => $from->setTimezone('Asia/Tehran')->format('Y-m-d'), 'to' => $to->setTimezone('Asia/Tehran')->format('Y-m-d')])]);
    }

    public function form(Request $r, ?Meeting $meeting = null)
    {
        $this->guard($r);
        if ($meeting) {
            abort_unless($this->access->manage($r->user(), $meeting), 403);
            abort_if(in_array($meeting->status, ['cancelled', 'completed'], true), 409);
            $meeting->load('participants');
        }

        return Inertia::render('Planning/Form', ['meeting' => $meeting, 'users' => User::operational()->where('status', 'active')->where('id', '!=', $r->user()->id)->orderBy('name')->get(['id', 'name'])]);
    }

    public function save(Request $r, ?Meeting $meeting = null)
    {
        $this->guard($r);
        if ($meeting) {
            abort_unless($this->access->manage($r->user(), $meeting), 403);
        }
        $v = $r->validate(['revision' => ($meeting ? 'required' : 'nullable').'|integer|min:1', 'title' => 'required|string|max:255', 'location' => 'nullable|string|max:500', 'starts_at' => 'required|date_format:Y-m-d\TH:i:s', 'ends_at' => 'required|date_format:Y-m-d\TH:i:s', 'status' => 'required|in:draft,scheduled', 'agenda' => 'present|array|max:50', 'agenda.*' => 'required|string|max:1000', 'participant_ids' => 'present|array|max:100', 'participant_ids.*' => 'required|integer|distinct|exists:users,id', 'reminder_minutes' => 'required|integer|in:0,5,15,30,60,1440']);
        $m = $this->service->save($r->user(), $v, $meeting);

        return redirect()->route('planning.meetings.show', $m)->with('success', 'جلسه ذخیره شد.');
    }

    public function show(Request $r, Meeting $meeting)
    {
        $this->guard($r);
        abort_unless($this->access->view($r->user(), $meeting), 404);
        $meeting->load(['organizer:id,name', 'participants.user:id,name']);

        return Inertia::render('Planning/Show', ['meeting' => $meeting, 'minutes' => $meeting->minutes()->orderByDesc('version')->get(), 'taskLinks' => $meeting->taskLinks()->with('task')->get()->map(fn ($l) => ['id' => $l->id, 'task' => $l->task && Gate::forUser($r->user())->allows('view', $l->task) ? $l->task->only(['id', 'title', 'status']) : null]), 'canManage' => $this->access->manage($r->user(), $meeting), 'canCreateTask' => in_array('organization', $r->user()->permissionScopes('tasks.create'), true), 'departments' => in_array('organization', $r->user()->permissionScopes('tasks.create'), true) ? Department::where('is_active', true)->orderBy('name')->get(['id', 'name']) : [], 'users' => $this->access->manage($r->user(), $meeting) ? User::operational()->where('status', 'active')->with(['departments:id,name', 'managedDepartments:id,name'])->orderBy('name')->get(['id', 'name']) : []]);
    }

    public function respond(Request $r, Meeting $meeting)
    {
        $this->guard($r);
        abort_unless($this->access->view($r->user(), $meeting), 404);
        $v = $r->validate(['revision' => 'required|integer|min:1', 'response' => 'required|in:accepted,tentative,declined']);
        DB::transaction(function () use ($r, $meeting, $v) {
            $m = Meeting::whereKey($meeting->id)->lockForUpdate()->firstOrFail();
            abort_unless($this->access->view($r->user(), $m), 404);
            abort_if($m->status !== 'scheduled' || $m->revision !== (int) $v['revision'], 409);
            $p = $m->participants()->where('user_id', $r->user()->id)->firstOrFail();
            $p->update(['response' => $v['response'], 'responded_at' => now()]);
            app(AuditService::class)->record('planning.invitation.responded', $m, null, ['response' => $v['response']]);
        });

        return back()->with('success', 'پاسخ دعوت ثبت شد.');
    }

    public function transition(Request $r, Meeting $meeting)
    {
        $this->guard($r);
        abort_unless($this->access->manage($r->user(), $meeting), 403);
        $v = $r->validate(['revision' => 'required|integer|min:1', 'status' => 'required|in:cancelled,completed', 'reason' => 'required_if:status,cancelled|nullable|string|max:2000']);
        $this->service->transition($meeting, $r->user(), $v['revision'], $v['status'], $v['reason'] ?? null);

        return back()->with('success', 'وضعیت جلسه ثبت شد.');
    }

    public function minutes(Request $r, Meeting $meeting)
    {
        $this->guard($r);
        abort_unless($this->access->manage($r->user(), $meeting), 403);
        $v = $r->validate(['revision' => 'required|integer|min:1', 'content' => 'required|string|max:30000']);
        DB::transaction(function () use ($r, $meeting, $v) {
            $m = $this->service->locked($meeting, $r->user(), $v['revision']);
            abort_if(! in_array($m->status, ['scheduled', 'completed'], true) || $m->starts_at->isFuture(), 409, 'صورت‌جلسه پس از شروع جلسه ثبت می‌شود.');
            $m->minutes()->create(['writer_id' => $r->user()->id, 'version' => ($m->minutes()->max('version') ?? 0) + 1, 'content' => $v['content'], 'published_at' => now()]);
            $m->increment('revision');
            app(AuditService::class)->record('planning.minutes.published', $m, null, ['revision' => $m->revision]);
            $this->service->notify($m, 'minutes', 'صورت‌جلسه منتشر شد');
        });

        return back()->with('success', 'نسخهٔ جدید صورت‌جلسه منتشر شد.');
    }

    public function task(Request $r, Meeting $meeting, CreateTaskAction $create)
    {
        $this->guard($r);
        abort_unless($this->access->manage($r->user(), $meeting), 403);
        $v = $r->validate(['revision' => 'required|integer|min:1', 'request_key' => 'required|uuid', 'task_id' => 'nullable|integer|exists:tasks,id', 'title' => 'required_without:task_id|nullable|string|max:255', 'description' => 'nullable|string|max:10000', 'department_id' => 'required_without:task_id|nullable|integer|exists:departments,id', 'assignee_id' => 'required_without:task_id|nullable|integer|exists:users,id', 'due_date' => 'nullable|date_format:Y-m-d']);
        DB::transaction(function () use ($r, $meeting, $v, $create) {
            $m = $this->service->locked($meeting, $r->user(), $v['revision']);
            abort_if(! in_array($m->status, ['scheduled', 'completed'], true), 409);
            if ($m->taskLinks()->where('request_key', $v['request_key'])->exists()) {
                return;
            }
            if (! empty($v['task_id'])) {
                $task = Task::findOrFail($v['task_id']);
                abort_unless(Gate::forUser($r->user())->allows('view', $task), 403);
            } else {
                abort_unless(in_array('organization', $r->user()->permissionScopes('tasks.create'), true), 403);
                Gate::forUser($r->user())->authorize('create', Task::class);
                $assignee = User::operational()->where('status', 'active')->findOrFail($v['assignee_id']);
                abort_unless($assignee->departments()->where('departments.id', $v['department_id'])->exists() || $assignee->managedDepartments()->whereKey($v['department_id'])->exists(), 422, 'مسئول باید عضو واحد انتخاب‌شده باشد.');
                $task = $create->execute(['title' => $v['title'], 'description' => $v['description'] ?? null, 'department_id' => $v['department_id'], 'assignee_id' => $assignee->id, 'due_date' => $v['due_date'] ?? null], $r->user());
            }
            $m->taskLinks()->firstOrCreate(['task_id' => $task->id], ['request_key' => $v['request_key'], 'created_by' => $r->user()->id]);
            app(AuditService::class)->record('planning.task.linked', $m, null, ['task_id' => $task->id]);
        });

        return back()->with('success', 'مصوبه به دستورکار متصل شد.');
    }

    public function tasks(Request $r)
    {
        $this->guard($r);
        $v = $r->validate(['q' => 'required|string|min:2|max:150']);
        $q = app(TaskAccessService::class)->applyScope(Task::query()->where('is_active', true), $r->user(), 'tasks.view');

        return response()->json($q->where('title', 'like', '%'.str_replace(['[', '%', '_'], ['[[]', '[%]', '[_]'], $v['q']).'%')->latest('id')->limit(25)->get(['id', 'title']));
    }

    public function calendar(Request $r, CalendarExport $export)
    {
        $this->guard($r);
        [$from,$to] = $this->range($r);
        $items = $this->access->visible($r->user())->where('status', '!=', 'draft')->where('starts_at', '<=', $to)->where('ends_at', '>=', $from)->orderBy('starts_at')->limit(1001)->get();
        abort_if($items->count() > 1000, 422, 'بازهٔ کوچک‌تری برای خروجی انتخاب کنید.');

        return response($export->render($items), 200, ['Content-Type' => 'text/calendar; charset=UTF-8', 'Content-Disposition' => 'attachment; filename="office-calendar.ics"', 'Cache-Control' => 'private, no-store']);
    }
}
