<?php

namespace App\Modules\Payroll\Services;

use App\Core\Departments\Models\Department;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use App\Shared\Support\RequestSchema;

final class PayrollAccess
{
    public function ready(): bool
    {
        return RequestSchema::hasTable('payroll_settings');
    }

    public function settings(): object
    {
        return DB::table('payroll_settings')->where('id', 1)->firstOrFail();
    }

    public function configure(User $user): bool
    {
        return $user->isActive() && $user->hasPermission('settings.manage');
    }

    public function manager(User $user): bool
    {
        if (! $user->isActive() || ! $this->ready()) {
            return false;
        }

        return Department::where('is_active', true)->whereKey($this->settings()->department_id)->where('manager_id', $user->id)->exists();
    }

    public function staff(User $user): bool
    {
        if ($this->manager($user)) {
            return true;
        }
        if (! $user->isActive() || ! $this->ready()) {
            return false;
        }
        $settings = $this->settings();

        return $settings->department_id
            && in_array($user->id, array_map('intval', json_decode($settings->delegates, true) ?? []), true)
            && $user->departments()->where('departments.is_active', true)->where('departments.id', $settings->department_id)->exists();
    }

    public function enter(User $user): bool
    {
        return $user->isActive() && $this->ready();
    }
}
