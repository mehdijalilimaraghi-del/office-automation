<?php

declare(strict_types=1);

namespace App\Modules\Email\Services;

use App\Core\Departments\Models\Department;
use App\Models\User;
use App\Modules\Email\Models\EmailAccount;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use App\Shared\Support\RequestSchema;

final class EmailAccess
{
    public function ready(): bool
    {
        return RequestSchema::hasTable('unit_email_accounts')
            && RequestSchema::hasTable('unit_email_delegates');
    }

    public function administer(User $user): bool
    {
        return $user->isActive() && $user->hasPermission('settings.manage');
    }

    public function manageUnit(User $user, Department $department): bool
    {
        return $user->isActive() && $department->is_active && $department->manager_id === $user->id;
    }

    public function unitIds(User $user): array
    {
        if (! $user->isActive()) {
            return [];
        }
        $managed = $user->managedDepartments()->where('is_active', true)->pluck('id');
        $delegated = DB::table('unit_email_delegates')->where('user_id', $user->id)->pluck('department_id');
        $member = $user->departments()->where('departments.is_active', true)->whereIn('departments.id', $delegated)->pluck('departments.id');

        return $managed->merge($member)->unique()->map(fn ($id) => (int) $id)->values()->all();
    }

    public function enter(User $user): bool
    {
        return $user->isActive() && $this->ready() && ($this->administer($user) || count($this->unitIds($user)) > 0);
    }

    public function accounts(User $user): Builder
    {
        return EmailAccount::query()->where('is_active', true)->whereIn('department_id', $this->unitIds($user));
    }

    public function mailbox(User $user, EmailAccount $account): bool
    {
        return $account->is_active && in_array((int) $account->department_id, $this->unitIds($user), true);
    }
}
