<?php

namespace App\Modules\Planning\Services;

use App\Modules\Planning\Models\Meeting;
use Illuminate\Support\Facades\DB;

final class MeetingReminders
{
    public function dispatch(): int
    {
        if (! app(MeetingAccess::class)->ready()) {
            return 0;
        }$sent = 0;
        Meeting::where('status', 'scheduled')->where('starts_at', '>', now('UTC'))->where('starts_at', '<=', now('UTC')->addDay())->orderBy('id')->chunkById(100, function ($items) use (&$sent) {
            foreach ($items as $item) {
                $sent += DB::transaction(function () use ($item) {
                    $m = Meeting::whereKey($item->id)->lockForUpdate()->first();
                    if (! $m || $m->status !== 'scheduled' || $m->starts_at->isPast() || $m->reminder_minutes === 0 || $m->starts_at->subMinutes($m->reminder_minutes)->isFuture()) {
                        return 0;
                    }

                    return app(MeetingService::class)->notify($m, 'reminder', 'یادآوری جلسه');
                });
            }
        });

        return $sent;
    }
}
