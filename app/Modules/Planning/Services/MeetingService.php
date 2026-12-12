<?php

namespace App\Modules\Planning\Services;

use App\Core\Audit\Services\AuditService;
use App\Models\User;
use App\Modules\Notifications\Services\ReminderDeliveryService;
use App\Modules\Planning\Models\Meeting;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class MeetingService
{
    public function locked(Meeting $meeting, User $u, int $revision): Meeting
    {
        $m = Meeting::whereKey($meeting->id)->lockForUpdate()->firstOrFail();
        abort_unless(app(MeetingAccess::class)->manage($u, $m), 403);
        abort_if($m->revision !== $revision, 409, 'جلسه تغییر کرده است؛ صفحه را تازه‌سازی کنید.');

        return $m;
    }

    public function save(User $u, array $data, ?Meeting $meeting = null): Meeting
    {
        return DB::transaction(function () use ($u, $data, $meeting) {
            $m = $meeting ? $this->locked($meeting, $u, $data['revision']) : new Meeting(['organizer_id' => $u->id]);
            if ($meeting) {
                abort_if(in_array($m->status, ['cancelled', 'completed'], true), 409, 'جلسه نهایی‌شده قابل ویرایش نیست.');
            }
            $start = CarbonImmutable::createFromFormat('Y-m-d\TH:i:s', $data['starts_at'], 'Asia/Tehran')->utc();
            $end = CarbonImmutable::createFromFormat('Y-m-d\TH:i:s', $data['ends_at'], 'Asia/Tehran')->utc();
            if ($end <= $start || $end->diffInHours($start, true) > 24) {
                throw ValidationException::withMessages(['ends_at' => 'پایان باید پس از شروع و حداکثر تا ۲۴ ساعت بعد باشد.']);
            }
            if ($data['status'] === 'scheduled' && $start->isPast()) {
                throw ValidationException::withMessages(['starts_at' => 'زمان شروع جلسه باید در آینده باشد.']);
            }
            if ($meeting && $m->status === 'scheduled' && $data['status'] === 'draft') {
                throw ValidationException::withMessages(['status' => 'برای توقف جلسهٔ دعوت‌شده، آن را لغو کنید.']);
            }
            $ids = array_values(array_diff(array_unique(array_map('intval', $data['participant_ids'])), [$u->id]));
            if (User::operational()->where('status', 'active')->whereIn('id', $ids)->count() !== count($ids)) {
                throw ValidationException::withMessages(['participant_ids' => 'همهٔ دعوت‌شده‌ها باید کاربر فعال باشند.']);
            }
            $timeChanged = $m->exists && (! $m->starts_at->equalTo($start) || ! $m->ends_at->equalTo($end));
            $m->fill(['title' => $data['title'], 'location' => $data['location'] ?? null, 'starts_at' => $start, 'ends_at' => $end, 'agenda' => $data['agenda'] ?? [], 'status' => $data['status'], 'reminder_minutes' => $data['reminder_minutes']]);
            if ($m->exists) {
                $m->revision++;
            }$m->save();
            $m->participants()->whereNotIn('user_id', $ids)->delete();
            foreach ($ids as $id) {
                $p = $m->participants()->firstOrCreate(['user_id' => $id], ['response' => 'pending']);
                if ($timeChanged) {
                    $p->update(['response' => 'pending', 'responded_at' => null]);
                }
            }
            app(AuditService::class)->record($meeting ? 'planning.meeting.updated' : 'planning.meeting.created', $m, null, ['revision' => $m->revision, 'status' => $m->status, 'participant_ids' => $ids, 'time_changed' => $timeChanged]);
            if ($m->status === 'scheduled') {
                $this->notify($m, 'invitation', 'دعوت یا تغییر جلسه');
            }

            return $m;
        });
    }

    public function notify(Meeting $m, string $kind, string $title): int
    {
        $sent = 0;
        $ids = $m->participants()->where('response', '!=', 'declined')->pluck('user_id')->push($m->organizer_id)->unique()->sort()->values();
        foreach ($ids as $id) {
            $u = User::find($id);
            if ($u && $u->isActive()) {
                $sent += (int) app(ReminderDeliveryService::class)->sendOnce($u, 'meeting:'.$m->id.':'.$m->revision.':'.$kind, ['type' => 'meeting_'.$kind, 'title' => $title, 'message' => $m->title, 'url' => route('planning.meetings.show', $m, false)]);
            }
        }

        return $sent;
    }

    public function transition(Meeting $meeting, User $u, int $revision, string $status, ?string $reason): void
    {
        DB::transaction(function () use ($meeting, $u, $revision, $status, $reason) {
            $m = $this->locked($meeting, $u, $revision);
            abort_unless($m->status === 'scheduled', 409, 'فقط جلسهٔ برنامه‌ریزی‌شده قابل پایان یا لغو است.');
            if ($status === 'completed' && $m->starts_at->isFuture()) {
                throw ValidationException::withMessages(['status' => 'جلسه هنوز شروع نشده است.']);
            }$m->update(['status' => $status, 'revision' => $m->revision + 1, 'cancellation_reason' => $reason]);
            app(AuditService::class)->record('planning.meeting.'.$status, $m, null, ['revision' => $m->revision]);
            $this->notify($m, $status, $status === 'cancelled' ? 'جلسه لغو شد' : 'جلسه پایان یافت');
        });
    }
}
