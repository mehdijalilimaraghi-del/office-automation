<?php

namespace App\Modules\Tasks\Services;

use App\Models\User;
use App\Modules\Tasks\Actions\CreateTaskAction;
use App\Modules\Tasks\Models\Task;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class TaskTemplateService
{
    public function snapshot(User $u, Task $task): array
    {
        Gate::forUser($u)->authorize('view', $task);
        Gate::forUser($u)->authorize('create', [Task::class, $task->project_id]);
        abort_unless($task->is_active, 422);
        $data = $task->only(['title', 'description', 'project_id', 'section_id', 'department_id', 'assignee_id', 'priority', 'external_organization_id', 'external_department_id']);
        $data['custom_fields'] = $task->customFieldValues()->with('field')->get()->mapWithKeys(fn ($value) => [$value->field->key => $value->value])->all();
        $data['duration_days'] = $task->start_date && $task->due_date ? max(0, (int) $task->start_date->diffInDays($task->due_date, false)) : 0;
        if ($task->section_id && $task->assignee_id) {
            $section = $task->section()->with('department')->first();
            if ($section && $section->department && (int) $section->department->manager_id !== (int) $task->assignee_id) {
                $data['delegate_to_employee'] = true;
                $data['delegate_assignee_id'] = $task->assignee_id;
            }
        }

        return $data;
    }

    public function create(User $u, Task $template, array $snapshot, CarbonImmutable $at): Task
    {
        abort_unless($u->isActive() && $template->is_active, 403);
        Gate::forUser($u)->authorize('view', $template);
        Gate::forUser($u)->authorize('create', [Task::class, $snapshot['project_id'] ?? null]);
        $data = $snapshot;
        $id = $data['delegate_assignee_id'] ?? $data['assignee_id'] ?? null;
        if ($id && ! User::whereKey($id)->where('status', 'active')->exists()) {
            throw ValidationException::withMessages(['assignee_id' => 'مسئول الگو غیرفعال یا حذف شده است.']);
        }$local = $at->setTimezone('Asia/Tehran');
        $data['start_date'] = $local->format('Y-m-d');
        $data['due_date'] = $local->addDays((int) ($data['duration_days'] ?? 0))->format('Y-m-d');
        unset($data['duration_days']);

        return app(CreateTaskAction::class)->execute($data, $u);
    }
}
