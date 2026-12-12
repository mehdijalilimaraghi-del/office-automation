<?php

namespace App\Modules\Operations\Services;

use App\Core\Departments\Models\Department;
use App\Models\User;
use App\Modules\Operations\Models\ChatChannel;
use App\Modules\Operations\Models\ChatMember;
use App\Modules\Operations\Models\ChatMessage;
use Illuminate\Database\Eloquent\Builder;

final class ChatAccess
{
    public function member(User $u, ChatChannel $c): ?ChatMember
    {
        if (! $u->isActive()) {
            return null;
        }
        if ($c->department_id && ! Department::whereKey($c->department_id)->where('is_active', true)->where(fn ($q) => $q->where('manager_id', $u->id)->orWhereHas('members', fn ($m) => $m->where('users.id', $u->id)))->exists()) {
            return null;
        }

        return $c->members()->where('user_id', $u->id)->where('is_active', true)->first();
    }

    public function manage(User $u, ChatChannel $c): bool
    {
        if (! $u->isActive() || $c->kind === 'direct') {
            return false;
        }
        if ($c->department_id) {
            return Department::whereKey($c->department_id)->where('is_active', true)->where('manager_id', $u->id)->exists();
        }

        return $c->created_by === $u->id && $this->member($u, $c) !== null;
    }

    public function visible(User $u): Builder
    {
        $q = ChatChannel::query();
        if (! $u->isActive()) {
            return $q->whereRaw('1=0');
        }

        return $q->whereHas('members', fn ($m) => $m->where('user_id', $u->id)->where('is_active', true))->where(fn ($q) => $q->whereNull('department_id')->orWhereIn('department_id', Department::where('is_active', true)->where(fn ($d) => $d->where('manager_id', $u->id)->orWhereHas('members', fn ($m) => $m->where('users.id', $u->id)))->select('id')));
    }

    public function message(User $u, ChatMessage $message): bool
    {
        $member = $this->member($u, $message->channel);

        return $member !== null && $message->id > $member->visible_after_id;
    }
}
