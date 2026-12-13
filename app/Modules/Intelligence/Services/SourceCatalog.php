<?php

namespace App\Modules\Intelligence\Services;

use App\Core\Departments\Models\Department;
use App\Models\User;
use App\Modules\Correspondence\Models\Correspondence;
use App\Modules\Correspondence\Services\CorrespondenceAccessService;
use App\Modules\Operations\Models\BusinessRequest;
use App\Modules\Operations\Services\OperationsAccess;
use App\Modules\Sales\Models\SalesDocument;
use App\Modules\Sales\Services\SalesAccess;
use App\Modules\Sales\Tax\TaxAccess;
use App\Modules\Tasks\Models\Task;
use App\Modules\Tasks\Services\TaskAccessService;
use App\Modules\Telephony\Models\CallRecord;
use App\Modules\Telephony\Services\TelephonyAccessService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;

final class SourceCatalog
{
    public const TYPES = ['task', 'letter', 'request', 'sales_document', 'call'];

    public const LABELS = ['task' => 'دستورکارها', 'letter' => 'مکاتبات', 'request' => 'درخواست‌های سازمانی', 'sales_document' => 'اسناد فروش', 'call' => 'تماس‌ها'];

    public function definition(string $type): array
    {
        return match ($type) {
            'task' => [Task::class, 'title', 'status', 'created_at', ['created_at', 'review_requested_at', 'due_date']],'letter' => [Correspondence::class, 'subject', 'workflow_state', 'created_at', ['created_at', 'registered_at']],'request' => [BusinessRequest::class, 'title', 'status', 'created_at', ['created_at', 'submitted_at']],'sales_document' => [SalesDocument::class, 'subject', 'status', 'created_at', ['created_at', 'submitted_at']],'call' => [CallRecord::class, null, 'result', 'started_at', ['started_at']],default => abort(404)
        };
    }

    public function query(User $u, string $type): Builder
    {
        $class = $this->definition($type)[0];
        $q = $class::query();
        if (! $u->isActive()) {
            return $q->whereRaw('1=0');
        }

        return match ($type) {
            'task' => app(TaskAccessService::class)->applyScope($q->where('is_active', true), $u, 'tasks.view'),'letter' => app(CorrespondenceAccessService::class)->visibleToQuery($q, $u),'request' => app(OperationsAccess::class)->visible($u),'sales_document' => $this->sales($u),'call' => config('telephony.enabled', false) ? app(TelephonyAccessService::class)->scope($q, $u) : $q->whereRaw('1=0')
        };
    }

    private function sales(User $u): Builder
    {
        $access = app(SalesAccess::class);
        $q = SalesDocument::query();
        if (! $access->ready()) {
            return $q->whereRaw('1=0');
        }

        return $q->where(function ($q) use ($u, $access) {
            if ($access->staff($u)) {
                $q->whereIn('customer_id', $access->customers($u)->select('id'));
            } else {
                $q->whereRaw('1=0');
            }$q->orWhereIn('id', $access->pending($u)->select('id'))->orWhereIn('id', $access->participated($u)->select('id'));
            if (app(TaxAccess::class)->allowed($u, 'inquire')) {
                $q->orWhere(fn ($q) => $q->where('kind', 'invoice')->where(fn ($q) => $q->where('status', 'approved')->orWhereHas('taxDispatch')));
            }
        });
    }

    public function find(string $type, int $id): ?Model
    {
        $class = $this->definition($type)[0];

        return $class::find($id);
    }

    public function view(User $u, string $type, int $id): bool
    {
        return $this->query($u, $type)->whereKey($id)->exists();
    }

    public function title(string $type, Model $source): string
    {
        $field = $this->definition($type)[1];

        return $field ? (string) $source->$field : 'تماس شمارهٔ '.$source->id;
    }

    public function url(string $type, Model $source): string
    {
        if ($type === 'call') {
            return route('telephony.calls.index', ['record_id' => $source->id], false);
        }

        return route(match ($type) {
            'task' => 'tasks.show','letter' => 'correspondence.show','request' => 'operations.requests.show','sales_document' => 'sales.documents.show'
        }, $source, false);
    }

    public function department(string $type, Model $source): ?int
    {
        return match ($type) {
            'task','request' => $source->department_id ? (int) $source->department_id : null,'letter' => $source->current_department_id ? (int) $source->current_department_id : null,'sales_document' => $source->customer?->department_id,'call' => $source->target_department_id ?? $source->source_department_id
        };
    }

    public function timezone(string $type): string
    {
        return config('app.timezone', 'UTC');
    }

    public function date(string $type, Model $source, string $field): ?CarbonImmutable
    {
        abort_unless(in_array($field, $this->definition($type)[4], true) || $field === $this->definition($type)[3], 422);
        if ($type === 'task' && $field === 'review_requested_at' && $source->review_status !== 'pending') {
            return null;
        }
        $raw = $source->getRawOriginal($field);

        return $raw ? CarbonImmutable::parse($raw, $field === 'due_date' ? 'Asia/Tehran' : $this->timezone($type))->utc() : null;
    }

    public function range(Builder $q, string $type, CarbonImmutable $from, CarbonImmutable $to): Builder
    {
        $field = $q->getModel()->getTable().'.'.$this->definition($type)[3];

        return $q->where($field, '>=', $from->setTimezone($this->timezone($type))->format('Y-m-d H:i:s'))->where($field, '<', $to->addDay()->setTimezone($this->timezone($type))->format('Y-m-d H:i:s'));
    }

    public function recipients(string $type, Model $source, string $mode): array
    {
        $ids = [];
        if ($mode === 'current_approver') {
            if ($type === 'task') {
                if ($source->review_status !== 'pending') {
                    return [];
                }foreach (array_unique(array_filter([$source->department?->manager_id, $source->project?->manager_id])) as $id) {
                    $reviewer = User::find($id);
                    if ($reviewer && Gate::forUser($reviewer)->allows('review', $source)) {
                        $ids[] = $id;
                    }
                }
            } elseif ($source->approval_department_id) {
                $ids[] = Department::whereKey($source->approval_department_id)->where('is_active', true)->value('manager_id');
            } else {
                $ids[] = $source->current_approver_id ?? $source->current_user_id ?? null;
            }
        } elseif ($mode === 'manager') {
            $department = $this->department($type, $source);
            if ($department) {
                $ids[] = Department::whereKey($department)->where('is_active', true)->value('manager_id');
            }if ($type === 'task' && $source->project_id) {
                $ids[] = $source->project?->manager_id;
            }
        } else {
            $ids = match ($type) {
                'task' => [$source->assignee_id, $source->created_by],'letter' => [$source->current_user_id, $source->created_by],'request' => [$source->requester_id],'sales_document' => [$source->created_by],'call' => [$source->target_user_id, $source->source_user_id]
            };
        }$users = User::whereIn('id', array_filter($ids))->where('status', 'active')->orderBy('id')->get()->filter(fn ($u) => $this->view($u, $type, $source->id));

        return $users->all();
    }

    public function canConfigure(User $u): bool
    {
        return $u->isActive() && ($u->hasPermission('settings.manage') || $u->managedDepartments()->where('is_active', true)->exists() || $u->hasPermission('workflows.create'));
    }

    public function openStatuses(string $type): array
    {
        return match ($type) {
            'task' => ['todo', 'observed', 'in_progress'],'letter' => ['awaiting_registration', 'awaiting_manager_approval', 'letter_draft_pending_manager', 'unspecified', 'in_progress', 'general_review_pending_manager', 'letter_creation_by_manager', 'letter_draft_pending_employee', 'assigned_to_employee', 'result_pending_manager', 'returned_for_correction', 'awaiting_dispatch', 'project_review_pending_manager', 'project_request_approved', 'approved_for_registration'],'request' => ['draft', 'submitted', 'returned', 'approved'],'sales_document' => ['draft', 'submitted'],default => []
        };
    }

    public function terminal(string $type, Model $source): bool
    {
        return match ($type) {
            'task' => $source->isFinalized(),'letter' => in_array($source->workflow_state, ['completed_with_result', 'workflow_completed', 'letter_registered', 'dispatched'], true),'request' => in_array($source->status, ['rejected', 'withdrawn', 'fulfilled', 'cancelled'], true) || ($source->status === 'approved' && in_array($source->kind, ['leave', 'purchase_order'], true)),'sales_document' => in_array($source->status, ['approved', 'rejected', 'cancelled', 'converted'], true),'call' => true
        };
    }
}
