<?php

declare(strict_types=1);

namespace App\Core\ExternalParties\Services;

use App\Core\Departments\Models\Department;
use App\Core\Settings\Services\OrganizationDepartmentRoleService;
use App\Core\Settings\Services\SystemSettingsService;
use App\Models\User;

final class PhonebookAccessService
{
    /** Preserve legacy contact permissions until an organization opts into unit ownership. */
    public function mayEditExistingContacts(User $user): bool
    {
        return $user->isActive() && (app(OrganizationDepartmentRoleService::class)->departmentId(OrganizationDepartmentRoleService::PHONEBOOK) === null || $this->mayManage($user));
    }

    public function department(): ?Department
    {
        $id = app(OrganizationDepartmentRoleService::class)->activeDepartmentId(OrganizationDepartmentRoleService::PHONEBOOK);

        return $id ? Department::query()->find($id) : null;
    }

    public function mayAssign(User $user): bool
    {
        return $user->isActive() && ($user->hasPermission('settings.manage') || $this->department()?->manager_id === $user->id);
    }

    public function responsibleId(): ?int
    {
        $values = app(SystemSettingsService::class)->get(['organization.phonebook.department_id' => null, 'organization.phonebook.user_id' => null]);
        $unit = $this->department();
        if (! $unit || (int) $values['organization.phonebook.department_id'] !== $unit->id) {
            return null;
        }

        return $unit->members()->operational()->where('status', 'active')->where('users.id', $values['organization.phonebook.user_id'])->value('users.id');
    }

    public function mayManage(User $user): bool
    {
        return $user->isActive() && ($this->mayAssign($user) || $this->responsibleId() === $user->id);
    }
}
