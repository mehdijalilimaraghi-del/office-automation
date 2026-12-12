<?php

namespace App\Modules\Planning\Services;

use App\Core\Audit\Services\AuditService;
use App\Models\User;
use App\Modules\Planning\Models\TaskRecurrence;
use App\Modules\Tasks\Actions\CreateTaskAction;
use App\Modules\Tasks\Models\Task;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

final class TaskPlanning
{
    public function hierarchy(User $user, Task $parent, Task $child): void
    {
        DB::transaction(function () use ($user, $parent, $child) {
            DB::table('planning_controls')->where('id', 1)->lockForUpdate()->first();
            foreach (Task::whereIn('id', [$parent->id, $child->id])->orderBy('id')->lockForUpdate()->get() as $task) {
                Gate::forUser($user)->authorize('update', $task);
            }
            abort_if($parent->id === $child->id, 422, 'دستورکار نمی‌تواند زیرمجموعهٔ خودش باشد.');
            if (DB::table('planning_subtasks')->where('child_id', $child->id)->exists()) {
                throw ValidationException::withMessages(['child_id' => 'این دستورکار از قبل والد دارد؛ ابتدا ارتباط قبلی را جدا کنید.']);
            }
            $next = $parent->id;
            for ($level = 0; $level < 100; $level++) {
                if ($next === $child->id) {
                    throw ValidationException::withMessages(['child_id' => 'این ارتباط حلقه ایجاد می‌کند.']);
                }
                $up = DB::table('planning_subtasks')->where('child_id', $next)->value('parent_id');
                if (! $up) {
                    break;
                }$next = (int) $up;
            }
            abort_if($level >= 100, 422, 'عمق ساختار بیش از حد مجاز است.');
            DB::table('planning_subtasks')->insert(['parent_id' => $parent->id, 'child_id' => $child->id, 'created_by' => $user->id, 'created_at' => now(), 'updated_at' => now()]);
            app(AuditService::class)->record('planning.subtask.linked', $parent, null, ['child_id' => $child->id]);
        });
    }

    public function recur(User $u, Task $task, array $v): TaskRecurrence
    {
        Gate::forUser($u)->authorize('view', $task);
        Gate::forUser($u)->authorize('create', [Task::class, $task->project_id]);
        abort_if(! $task->is_active, 422, 'الگو باید فعال باشد.');
        $at = CarbonImmutable::createFromFormat('Y-m-d\TH:i:s', $v['next_at'], 'Asia/Tehran');
        if ($at->isPast() || $at->isAfter(now()->addYears(2))) {
            throw ValidationException::withMessages(['next_at' => 'شروع تکرار باید در آینده و حداکثر دو سال بعد باشد.']);
        }
        if (! empty($v['until_date']) && $v['until_date'] < $at->format('Y-m-d')) {
            throw ValidationException::withMessages(['until_date' => 'پایان تکرار نباید پیش از شروع آن باشد.']);
        }
        $snapshot = $task->only(['title', 'description', 'project_id', 'section_id', 'department_id', 'assignee_id', 'priority', 'external_organization_id', 'external_department_id']);
        $snapshot['custom_fields'] = $task->customFieldValues()->with('field')->get()->mapWithKeys(fn ($value) => [$value->field->key => $value->value])->all();
        $snapshot['duration_days'] = $task->start_date && $task->due_date ? max(0, (int) $task->start_date->diffInDays($task->due_date, false)) : 0;
        if ($task->section_id && $task->assignee_id) {
            $section = $task->section()->with('department')->first();
            if ($section && $section->department && (int) $section->department->manager_id !== (int) $task->assignee_id) {
                $snapshot['delegate_to_employee'] = true;
                $snapshot['delegate_assignee_id'] = $task->assignee_id;
            }
        }

        return DB::transaction(function () use ($u, $task, $v, $at, $snapshot) {
            $locked = User::whereKey($u->id)->lockForUpdate()->firstOrFail();
            abort_unless($locked->isActive(), 403);
            $r = TaskRecurrence::firstOrCreate(['owner_id' => $u->id, 'request_key' => $v['request_key']], ['template_task_id' => $task->id, 'snapshot' => $snapshot, 'cadence' => $v['cadence'], 'next_at' => $at->utc(), 'anchor_day' => $v['cadence'] === 'monthly' ? $this->persianCalendar($at)->get(\IntlCalendar::FIELD_DAY_OF_MONTH) : $at->day, 'until_date' => $v['until_date'] ?? null]);
            app(AuditService::class)->record('planning.recurrence.created', $r, null, ['template_task_id' => $task->id]);

            return $r;
        });
    }

    private function persianCalendar(CarbonImmutable $at): \IntlCalendar
    {
        if (! class_exists(\IntlCalendar::class)) {
            throw ValidationException::withMessages(['cadence' => 'تکرار ماهانهٔ شمسی به افزونهٔ Intl در تنظیمات PHP نیاز دارد.']);
        }
        $calendar = \IntlCalendar::createInstance('Asia/Tehran', 'en_US@calendar=persian');
        $calendar->setTime($at->getTimestamp() * 1000);

        return $calendar;
    }

    public function advance(TaskRecurrence $r, CarbonImmutable $at): CarbonImmutable
    {
        $local = $at->setTimezone('Asia/Tehran');
        if ($r->cadence === 'monthly') {
            $calendar = $this->persianCalendar($at);
            $calendar->set(\IntlCalendar::FIELD_DAY_OF_MONTH, 1);
            $calendar->add(\IntlCalendar::FIELD_MONTH, 1);
            $calendar->set(\IntlCalendar::FIELD_DAY_OF_MONTH, min($r->anchor_day, $calendar->getActualMaximum(\IntlCalendar::FIELD_DAY_OF_MONTH)));

            return CarbonImmutable::createFromTimestampUTC((int) ($calendar->getTime() / 1000));
        }

        return ($r->cadence === 'daily' ? $local->addDay() : $local->addWeek())->utc();
    }

    public function dispatch(): int
    {
        if (! Schema::hasTable('planning_recurrences')) {
            return 0;
        }$created = 0;
        foreach (TaskRecurrence::where('is_active', true)->where('next_at', '<=', now('UTC'))->orderBy('next_at')->limit(25)->get() as $item) {
            try {
                $created += DB::transaction(function () use ($item) {
                    $r = TaskRecurrence::whereKey($item->id)->lockForUpdate()->first();
                    if (! $r || ! $r->is_active || $r->next_at->isFuture()) {
                        return 0;
                    }$u = User::find($r->owner_id);
                    $template = $r->template;
                    if (! $u || ! $u->isActive() || ! $template || ! $template->is_active || ! Gate::forUser($u)->allows('view', $template) || ! Gate::forUser($u)->allows('create', [Task::class, $template->project_id])) {
                        $r->update(['is_active' => false, 'paused_reason' => 'authorization_changed', 'revision' => $r->revision + 1]);

                        return 0;
                    }
                    $at = $r->next_at;
                    $date = $at->setTimezone('Asia/Tehran')->format('Y-m-d');
                    if ($r->until_date && $date > (string) $r->until_date) {
                        $r->update(['is_active' => false, 'paused_reason' => 'finished', 'revision' => $r->revision + 1]);

                        return 0;
                    }
                    if (DB::table('planning_occurrences')->where('recurrence_id', $r->id)->where('occurrence_at', $at)->exists()) {
                        return 0;
                    }
                    $data = $r->snapshot;
                    $assignee = User::find($data['delegate_assignee_id'] ?? $data['assignee_id']);
                    if ($assignee && ! $assignee->isActive()) {
                        throw ValidationException::withMessages(['assignee_id' => 'مسئول الگو غیرفعال است.']);
                    }
                    $data['start_date'] = $date;
                    $data['due_date'] = $at->setTimezone('Asia/Tehran')->addDays($data['duration_days'])->format('Y-m-d');
                    unset($data['duration_days']);
                    $task = app(CreateTaskAction::class)->execute($data, $u);
                    DB::table('planning_occurrences')->insert(['recurrence_id' => $r->id, 'task_id' => $task->id, 'occurrence_at' => $at, 'created_at' => now()]);
                    $next = $this->advance($r, $at);
                    for ($i = 0; $next->isPast() && $i < 3660; $i++) {
                        $next = $this->advance($r, $next);
                    }if ($next->isPast()) {
                        throw new \RuntimeException('Recurrence exceeded catch-up bound.');
                    }
                    $r->update(['next_at' => $next, 'revision' => $r->revision + 1]);
                    app(AuditService::class)->record('planning.recurrence.generated', $r, null, ['task_id' => $task->id]);

                    return 1;
                });
            } catch (\InvalidArgumentException|ValidationException $e) {
                TaskRecurrence::whereKey($item->id)->where('revision',$item->revision)->where('is_active',true)->update(['is_active' => false, 'paused_reason' => 'template_invalid', 'revision' => DB::raw('revision + 1')]);
            }
        }

return $created;
    }
}
