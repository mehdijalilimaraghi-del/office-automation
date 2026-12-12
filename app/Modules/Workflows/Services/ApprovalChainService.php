<?php

namespace App\Modules\Workflows\Services;

use App\Core\Departments\Models\Department;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/** Immutable, domain-neutral approval transitions; the caller persists its business state in a transaction. */
class ApprovalChainService
{
    public function resolve(array $step): User
    {
        if (! isset($step['type'],$step['id']) || (int) $step['id'] < 1 || ! in_array($step['type'], ['user', 'department'], true)) {
            throw ValidationException::withMessages(['approval' => 'مرحلهٔ تأیید معتبر نیست.']);
        }
        $user = $step['type'] === 'user' ? User::find($step['id']) : Department::where('is_active', true)->find($step['id'])?->manager;
        if (! $user || ! $user->isActive()) {
            throw ValidationException::withMessages(['approval' => 'تأییدکننده یا مدیر فعال برای این مرحله وجود ندارد.']);
        }

        return $user;
    }

    /** @return array{completed:bool,next_position:int,next_actor:?User} */
    public function approve(array $policy, int $position, User $actor, array $completedActorIds): array
    {
        if (count($policy) < 1 || count($policy) > 20 || ! isset($policy[$position])) {
            throw ValidationException::withMessages(['approval' => 'ترتیب تأیید معتبر نیست.']);
        }
        abort_unless($actor->isActive() && $this->resolve($policy[$position])->id === $actor->id, 403);
        if (in_array($actor->id, array_map('intval', $completedActorIds), true)) {
            throw ValidationException::withMessages(['approval' => 'هر مرحله باید توسط تأییدکنندهٔ متفاوت انجام شود.']);
        }
        $next = $position + 1;
        $user = $next < count($policy) ? $this->resolve($policy[$next]) : null;
        if ($user && ($user->id === $actor->id || in_array($user->id, array_map('intval', $completedActorIds), true))) {
            throw ValidationException::withMessages(['approval' => 'تأیید مرحلهٔ بعد نیازمند شخص متفاوت است.']);
        }

        return ['completed' => $user === null, 'next_position' => $next, 'next_actor' => $user];
    }
}
