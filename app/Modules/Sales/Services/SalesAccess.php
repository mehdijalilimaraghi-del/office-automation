<?php

namespace App\Modules\Sales\Services;

use App\Core\Departments\Models\Department;
use App\Models\User;
use App\Modules\Sales\Models\Activity;
use App\Modules\Sales\Models\Customer;
use App\Modules\Sales\Models\SalesDocument;
use App\Modules\Sales\Models\SalesSetting;
use App\Modules\Sales\Tax\TaxAccess;
use Illuminate\Database\Eloquent\Builder;
use App\Shared\Support\RequestSchema;

class SalesAccess
{
    public function ready(): bool
    {
        return RequestSchema::hasTable('sales_settings') && RequestSchema::hasTable('sales_documents') && RequestSchema::hasTable('sales_tax_dispatches') && RequestSchema::hasColumn('sales_documents', 'invoice_subject');
    }

    public function admin(User $u): bool
    {
        return $u->isActive() && $u->hasPermission('settings.manage');
    }

    public function configuration(): array
    {
        return SalesSetting::findOrFail(1)->configuration;
    }

    public function staff(User $u): bool
    {
        if (! $u->isActive() || ! $this->ready()) {
            return false;
        }
        if ($this->admin($u)) {
            return true;
        }
        $s = $this->configuration();
        $d = Department::where('is_active', true)->find($s['department_id']);

        return $d && ((int) $d->manager_id === $u->id || (in_array($u->id, $s['delegates'], true) && $u->departments()->where('departments.id', $d->id)->exists()));
    }

    public function followups(User $u): Builder
    {
        $query = Activity::whereNotNull('next_at')->whereHas('task', fn ($task) => $task->where('assignee_id', $u->id)->whereNotIn('status', ['completed', 'cancelled', 'cannot_continue']));
        if (! $this->staff($u)) {
            return $query->whereRaw('1=0');
        }

        return $query->whereIn('customer_id', $this->customers($u)->select('id'));
    }

    public function pending(User $u): Builder
    {
        return SalesDocument::query()->when(! $u->isActive(), fn ($q) => $q->whereRaw('1=0'))->where('status', 'submitted')->where(function (Builder $q) use ($u) {
            $q->where('current_approver_id', $u->id)->orWhereIn('approval_department_id', Department::where('is_active', true)->where('manager_id', $u->id)->select('id'));
        });
    }

    public function participated(User $u): Builder
    {
        return SalesDocument::query()->whereNotNull('approval_policy')->whereHas('events', function ($q) use ($u) {
            $q->where('actor_id', $u->id)->whereIn('action', ['approved_step', 'returned', 'rejected'])->whereColumn('sales_events.approval_generation', 'sales_documents.approval_generation');
        });
    }

    public function enter(User $u): bool
    {
        return $u->isActive() && $this->ready() && ($this->staff($u) || app(TaxAccess::class)->allowed($u, 'inquire') || $this->pending($u)->exists() || $this->participated($u)->exists());
    }

    public function customers(User $u): Builder
    {
        return Customer::query()->when(! $this->admin($u), fn (Builder $q) => $q->where('department_id', $this->configuration()['department_id']));
    }

    public function customer(User $u, Customer $c): bool
    {
        return $this->staff($u) && ($this->admin($u) || (int) $c->department_id === (int) $this->configuration()['department_id']);
    }

    public function document(User $u, SalesDocument $d): bool
    {
        return $u->isActive() && (($d->kind === 'invoice' && ($d->status === 'approved' || $d->taxDispatch !== null) && app(TaxAccess::class)->allowed($u, 'inquire')) || $this->customer($u, $d->customer) || $this->pending($u)->whereKey($d->id)->exists() || $this->participated($u)->whereKey($d->id)->exists());
    }
}
