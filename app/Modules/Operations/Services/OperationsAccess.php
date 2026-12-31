<?php

namespace App\Modules\Operations\Services;

use App\Core\Departments\Models\Department;
use App\Models\User;
use App\Modules\Operations\Models\BusinessRequest;
use App\Modules\Operations\Models\OperationsSetting;
use Illuminate\Database\Eloquent\Builder;
use App\Shared\Support\RequestSchema;

final class OperationsAccess
{
    public const DOMAINS = ['hr', 'procurement', 'inventory', 'assets'];

    public const KINDS = ['personnel' => 'hr', 'leave' => 'hr', 'purchase' => 'procurement', 'purchase_order' => 'procurement', 'stock' => 'inventory', 'asset' => 'assets', 'maintenance' => 'assets'];

    public function ready(): bool
    {
        return RequestSchema::hasTable('operations_requests') && RequestSchema::hasTable('operations_settings');
    }

    public function config(): array
    {
        return OperationsSetting::findOrFail(1)->configuration;
    }

    public function manager(User $u, string $domain): bool
    {
        if (! $u->isActive() || ! in_array($domain, self::DOMAINS, true) || ! $this->ready()) {
            return false;
        }
        $id = $this->config()[$domain]['department_id'] ?? null;

        return $id && Department::whereKey($id)->where('is_active', true)->where('manager_id', $u->id)->exists();
    }

    public function staff(User $u, string $domain): bool
    {
        if (! $u->isActive() || ! in_array($domain, self::DOMAINS, true) || ! $this->ready()) {
            return false;
        }
        $c = $this->config()[$domain] ?? [];
        $id = $c['department_id'] ?? null;
        if (! $id) {
            return false;
        }
        if ($this->manager($u, $domain)) {
            return true;
        }

        return in_array($u->id, array_map('intval', $c['delegates'] ?? []), true) && $u->departments()->where('departments.id', $id)->where('departments.is_active', true)->exists();
    }

    public function pending(User $u): Builder
    {
        return BusinessRequest::query()->when(! $u->isActive(), fn ($q) => $q->whereRaw('1=0'))->where('status', 'submitted')->where(fn ($q) => $q->where(fn ($q) => $q->whereNull('approval_department_id')->where('current_approver_id', $u->id))->orWhereIn('approval_department_id', Department::where('is_active', true)->where('manager_id', $u->id)->select('id')));
    }

    public function visible(User $u): Builder
    {
        $domains = [];
        foreach (self::DOMAINS as $domain) {
            if ($this->staff($u, $domain)) {
                $domains[] = $domain;
            }
        }
        $kinds = array_keys(array_filter(self::KINDS, fn ($domain) => in_array($domain, $domains, true)));

        return BusinessRequest::query()->when(! $u->isActive(), fn ($q) => $q->whereRaw('1=0'))->where(fn ($q) => $q->where('requester_id', $u->id)->orWhereIn('id', $this->pending($u)->select('id'))->orWhereHas('events', fn ($e) => $e->where('actor_id', $u->id)->whereColumn('operations_request_events.generation', 'operations_requests.generation')->whereIn('action', ['approved_step', 'approved', 'rejected', 'returned']))->orWhereIn('kind', $kinds));
    }

    public function view(User $u, BusinessRequest $r): bool
    {
        return $u->isActive() && $this->visible($u)->whereKey($r->id)->exists();
    }

    public function enter(User $u): bool
    {
        return $u->isActive() && $this->ready();
    }
}
