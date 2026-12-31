<?php

declare(strict_types=1);

namespace App\Modules\Telephony\Services;

use App\Core\Departments\Models\Department;
use App\Core\ExternalParties\Services\PhonebookAccessService;
use App\Models\User;
use App\Modules\Telephony\Models\CallRecord;
use App\Modules\Telephony\Models\Extension;
use App\Modules\Telephony\Models\UnitResponsibility;
use Illuminate\Database\Eloquent\Builder;

final class TelephonyAccessService
{
    public function administers(User $user): bool
    {
        return $user->isActive() && $user->hasPermission('settings.manage');
    }

    /** @return list<int> */
    public function departmentIds(User $user): array
    {
        if (! $user->isActive()) {
            return [];
        }
        $managed = $user->managedDepartments()->where('is_active', true)->pluck('departments.id');
        $assigned = UnitResponsibility::query()->where('user_id', $user->id)->pluck('department_id');
        // Removing membership or deactivating the department immediately revokes delegated access.
        $assigned = $user->departments()->where('departments.is_active', true)->whereIn('departments.id', $assigned)->pluck('departments.id');

        return $managed->merge($assigned)->map(fn ($id) => (int) $id)->unique()->values()->all();
    }

    public function canEnter(User $user): bool
    {
        if (! $user->isActive()) {
            return false;
        }

        return $this->administers($user) || app(PhonebookAccessService::class)->mayManage($user) || $this->departmentIds($user) !== []
            || Extension::query()->where('owner_type', 'user')->where('user_id', $user->id)->where('is_active', true)->exists()
            || CallRecord::query()->where('source_user_id', $user->id)->orWhere('target_user_id', $user->id)
                ->orWhereHas('followers', fn ($query) => $query->whereKey($user->id))
                ->orWhereHas('participants', fn ($query) => $query->where('user_id', $user->id))->exists()
            || app(FaxAccessService::class)->mayRead($user);
    }

    public function scope(Builder $query, User $user, bool $mailboxOnly = false): Builder
    {
        if (! $user->isActive()) {
            return $query->whereRaw('1 = 0');
        }
        if ($this->administers($user)) {
            return $query;
        }
        $departments = $this->departmentIds($user);

        return $query->where(function (Builder $query) use ($user, $departments, $mailboxOnly): void {
            $query->where('target_user_id', $user->id)->orWhereIn('target_department_id', $departments);
            $query->orWhereHas('followers', fn ($query) => $query->whereKey($user->id));
            if (! $mailboxOnly) {
                $query->orWhere('source_user_id', $user->id)->orWhereIn('source_department_id', $departments)
                    ->orWhereHas('participants', fn ($query) => $query->where('user_id', $user->id)->orWhereIn('department_id', $departments));
            }
        });
    }

    public function mayRead(CallRecord $record, User $user, bool $mailboxOnly = false): bool
    {
        return $this->scope(CallRecord::query()->whereKey($record->id), $user, $mailboxOnly)->exists();
    }

    public function mayAssign(User $user, Department $department): bool
    {
        return $user->isActive() && $department->is_active
            && ($this->administers($user) || (int) $department->manager_id === (int) $user->id);
    }
}
