<?php

declare(strict_types=1);

namespace App\Modules\Telephony\Services;

use App\Core\Settings\Services\OrganizationDepartmentRoleService;
use App\Models\User;

final class FaxAccessService
{
    public function mayRead(User $user): bool
    {
        return $user->isActive() && ($user->hasPermission('settings.manage')
            || ($user->hasPermission('correspondence.view') && app(OrganizationDepartmentRoleService::class)->userBelongsTo($user, OrganizationDepartmentRoleService::SECRETARIAT)));
    }

    public function maySend(User $user): bool
    {
        return $this->mayRead($user) && ($user->hasPermission('settings.manage') || $user->hasPermission('correspondence.create'));
    }
}
