<?php

namespace App\Modules\Planning\Services;

use App\Models\User;
use App\Modules\Planning\Models\Meeting;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Schema;

final class MeetingAccess
{
    public function ready(): bool
    {
        return Schema::hasTable('planning_meetings') && Schema::hasTable('planning_task_links');
    }

    public function visible(User $u): Builder
    {
        return Meeting::query()->when(! $u->isActive(), fn ($q) => $q->whereRaw('1=0'))->where(fn ($q) => $q->where('organizer_id', $u->id)->orWhere(fn ($q) => $q->where('status', '!=', 'draft')->whereHas('participants', fn ($p) => $p->where('user_id', $u->id))));
    }

    public function view(User $u, Meeting $m): bool
    {
        return $u->isActive() && $this->visible($u)->whereKey($m->id)->exists();
    }

    public function manage(User $u, Meeting $m): bool
    {
        return $u->isActive() && $m->organizer_id === $u->id;
    }
}
