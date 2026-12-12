<?php

namespace App\Modules\Operations\Services;

use App\Core\Audit\Services\AuditService;
use App\Models\User;
use App\Modules\Operations\Models\BusinessRequest;
use App\Modules\Operations\Models\LeaveAccount;
use App\Modules\Operations\Models\LeavePolicy;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class LeaveService
{
    private function account(int $user, int $policy): LeaveAccount
    {
        User::whereKey($user)->lockForUpdate()->firstOrFail();
        LeaveAccount::firstOrCreate(['user_id' => $user, 'policy_id' => $policy]);

        return LeaveAccount::where('user_id', $user)->where('policy_id', $policy)->lockForUpdate()->firstOrFail();
    }

    public function adjust(User $actor, User $employee, int $policy, int $minutes, string $reason, string $key): void
    {
        abort_unless(app(OperationsAccess::class)->staff($actor, 'hr'), 403);
        abort_if($minutes === 0 || abs($minutes) > 1000000, 422, 'مقدار اصلاح معتبر نیست.');
        DB::transaction(function () use ($actor, $employee, $policy, $minutes, $reason, $key) {
            LeavePolicy::whereKey($policy)->where('is_active', true)->firstOrFail();
            $a = $this->account($employee->id, $policy);
            $prior = DB::table('hr_leave_entries')->where('request_key', $key)->first();
            if ($prior) {
                abort_unless((int) $prior->account_id === $a->id && (int) $prior->delta_minutes === $minutes && $prior->kind === 'adjustment', 409, 'شناسهٔ اصلاح با اقدام دیگری استفاده شده است.');

                return;
            }abort_if($a->balance_minutes + $minutes > 2000000000 || $a->balance_minutes + $minutes < $a->reserved_minutes, 422, 'ماندهٔ جدید از مرخصی‌های رزروشده کمتر می‌شود.');
            $a->update(['balance_minutes' => $a->balance_minutes + $minutes]);
            DB::table('hr_leave_entries')->insert(['account_id' => $a->id, 'actor_id' => $actor->id, 'delta_minutes' => $minutes, 'kind' => 'adjustment', 'request_key' => $key, 'reason' => $reason, 'created_at' => now()]);
            app(AuditService::class)->record('hr.leave.adjusted', $a, null, ['delta_minutes' => $minutes, 'reason' => $reason]);
        });
    }

    public function reserve(BusinessRequest $r, User $actor): void
    {
        $v = $r->payload;
        $policy = LeavePolicy::whereKey($v['policy_id'])->where('is_active', true)->firstOrFail();
        $a = $this->account($r->requester_id, $policy->id);
        $existing = DB::table('hr_leave_reservations')->where('request_id', $r->id)->where('generation', $r->generation)->first();
        if ($existing) {
            return;
        }
        $minutes = (int) $v['requested_minutes'];
        $from = CarbonImmutable::createFromFormat('Y-m-d\TH:i:s', $v['starts_at'], 'Asia/Tehran')->utc();
        $to = CarbonImmutable::createFromFormat('Y-m-d\TH:i:s', $v['ends_at'], 'Asia/Tehran')->utc();
        $overlap = DB::table('hr_leave_reservations as hold')->join('hr_leave_accounts as account', 'account.id', '=', 'hold.account_id')->where('account.user_id', $r->requester_id)->where('hold.request_id', '!=', $r->id)->whereIn('hold.status', ['reserved', 'consumed'])->where('hold.starts_at', '<', $to)->where('hold.ends_at', '>', $from)->exists();
        if ($overlap) {
            throw ValidationException::withMessages(['payload.starts_at' => 'با درخواست مرخصی دیگری هم‌پوشانی دارد.']);
        }
        if ($policy->deducts_balance && $a->balance_minutes - $a->reserved_minutes < $minutes) {
            throw ValidationException::withMessages(['payload.requested_minutes' => 'ماندهٔ قابل استفاده کافی نیست.']);
        }
        DB::table('hr_leave_reservations')->insert(['request_id' => $r->id, 'generation' => $r->generation, 'account_id' => $a->id, 'minutes' => $policy->deducts_balance ? $minutes : 0, 'starts_at' => $from, 'ends_at' => $to, 'status' => 'reserved', 'created_at' => now(), 'updated_at' => now()]);
        if ($policy->deducts_balance) {
            $a->increment('reserved_minutes', $minutes);
        }
    }

    public function approve(BusinessRequest $r, User $actor): void
    {
        $hold = DB::table('hr_leave_reservations')->where('request_id', $r->id)->where('generation', $r->generation)->first();
        if (! $hold) {
            throw new \RuntimeException('Approved leave has no reservation.');
        }User::whereKey($r->requester_id)->lockForUpdate()->firstOrFail();
        $a = LeaveAccount::whereKey($hold->account_id)->lockForUpdate()->firstOrFail();
        if ($hold->status !== 'reserved') {
            return;
        }abort_if($a->reserved_minutes < $hold->minutes || $a->balance_minutes < $hold->minutes, 409, 'ماندهٔ مرخصی ناسازگار است.');
        $a->update(['balance_minutes' => $a->balance_minutes - $hold->minutes, 'reserved_minutes' => $a->reserved_minutes - $hold->minutes]);
        DB::table('hr_leave_reservations')->where('id', $hold->id)->update(['status' => 'consumed', 'updated_at' => now()]);
        DB::table('hr_leave_entries')->insert(['account_id' => $a->id, 'request_id' => $r->id, 'actor_id' => $actor->id, 'delta_minutes' => -$hold->minutes, 'kind' => 'approved_leave', 'request_key' => (string) Str::uuid(), 'reason' => 'مصرف مرخصی تأییدشده', 'created_at' => now()]);
    }

    public function release(BusinessRequest $r, User $actor): void
    {
        $hold = DB::table('hr_leave_reservations')->where('request_id', $r->id)->where('generation', $r->generation)->first();
        if (! $hold || $hold->status !== 'reserved') {
            return;
        }User::whereKey($r->requester_id)->lockForUpdate()->firstOrFail();
        $a = LeaveAccount::whereKey($hold->account_id)->lockForUpdate()->firstOrFail();
        abort_if($a->reserved_minutes < $hold->minutes, 409);
        $a->decrement('reserved_minutes', $hold->minutes);
        DB::table('hr_leave_reservations')->where('id', $hold->id)->update(['status' => 'released', 'updated_at' => now()]);
    }

    public function revokeApproved(User $actor, BusinessRequest $request, int $revision, string $reason): void
    {
        abort_unless(app(OperationsAccess::class)->staff($actor, 'hr'), 403);
        DB::transaction(function () use ($actor, $request, $revision, $reason) {
            $r = app(RequestService::class)->lock($request, $revision);
            abort_unless($r->kind === 'leave' && $r->status === 'approved', 409);
            $hold = DB::table('hr_leave_reservations')->where('request_id', $r->id)->where('generation', $r->generation)->first();
            abort_unless($hold && $hold->status === 'consumed', 409);
            User::whereKey($r->requester_id)->lockForUpdate()->firstOrFail();
            $a = LeaveAccount::whereKey($hold->account_id)->lockForUpdate()->firstOrFail();
            $a->increment('balance_minutes', $hold->minutes);
            DB::table('hr_leave_entries')->insert(['account_id' => $a->id, 'request_id' => $r->id, 'actor_id' => $actor->id, 'delta_minutes' => $hold->minutes, 'kind' => 'leave_reversal', 'request_key' => (string) Str::uuid(), 'reason' => $reason, 'created_at' => now()]);
            DB::table('hr_leave_reservations')->where('id', $hold->id)->update(['status' => 'reversed', 'updated_at' => now()]);
            $r->update(['status' => 'cancelled', 'revision' => $r->revision + 1]);
            $r->events()->create(['actor_id' => $actor->id, 'generation' => $r->generation, 'action' => 'cancelled', 'note' => $reason, 'created_at' => now()]);
            app(AuditService::class)->record('hr.leave.reversed', $r, null, ['reason' => $reason]);
        });
    }
}
