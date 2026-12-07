<?php

declare(strict_types=1);

namespace App\Modules\Telephony\Services;

use App\Core\Departments\Models\Department;
use App\Models\User;
use Illuminate\Support\Collection;

/** Directory-owned names; never trust a SIP client's advertised caller name. */
final class ExtensionIdentityService
{
    public function names(Collection $extensions): array
    {
        $users = User::query()->where('status', 'active')->whereIn('id', $extensions->pluck('user_id')->filter())
            ->with(['departments' => fn ($query) => $query->where('is_active', true)
                ->orderByPivot('is_primary', 'desc')->orderBy('departments.id'),
                'managedDepartments' => fn ($query) => $query->where('is_active', true)->orderBy('departments.id'),
            ])->get()->keyBy('id');
        $departments = Department::query()->where('is_active', true)
            ->whereIn('id', $extensions->pluck('department_id')->filter())->pluck('name', 'id');

        return $extensions->mapWithKeys(function ($extension) use ($users, $departments): array {
            $user = $users->get($extension->user_id);
            $name = $extension->owner_type === 'user' && $user
                ? implode(' — ', array_filter([$user->name, ($user->departments->first() ?? $user->managedDepartments->first())?->name]))
                : ($extension->owner_type === 'department' ? $departments->get($extension->department_id) : null);
            // Avoid XML/dialplan interpolation and SIP header control characters.
            $name = trim(preg_replace('/[^\p{L}\p{M}\p{N} \x{200c}._()—-]/u', '', $name ?: $extension->label));

            return [$extension->number => mb_substr($name ?: $extension->number, 0, 160)];
        })->all();
    }
}
