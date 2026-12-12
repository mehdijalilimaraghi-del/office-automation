<?php

namespace App\Modules\Operations\Services;

use App\Core\Audit\Services\AuditService;
use App\Core\Departments\Models\Department;
use App\Models\User;
use App\Modules\Operations\Models\BusinessRequest;
use App\Modules\Workflows\Services\ApprovalChainService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class RequestService
{
    private function event(BusinessRequest $r, User $u, string $action, ?string $note = null): void
    {
        $r->events()->create(['actor_id' => $u->id, 'generation' => $r->generation, 'action' => $action, 'note' => $note, 'created_at' => now()]);
        app(AuditService::class)->record('operations.request.'.$action, $r, null, ['revision' => $r->revision, 'generation' => $r->generation]);
    }

    public function lock(BusinessRequest $request, int $revision): BusinessRequest
    {
        $r = BusinessRequest::whereKey($request->id)->lockForUpdate()->firstOrFail();
        abort_if($r->revision !== $revision, 409, 'درخواست تغییر کرده است؛ صفحه را تازه‌سازی کنید.');

        return $r;
    }

    private function unit(User $u, int $id): Department
    {
        $unit = Department::where('is_active', true)->findOrFail($id);
        abort_unless($u->departments()->where('departments.id', $id)->exists() || $u->managedDepartments()->whereKey($id)->exists(), 403);

        return $unit;
    }

    public function save(User $u, array $data, ?BusinessRequest $request = null): BusinessRequest
    {
        abort_unless($u->isActive(), 403);

        return DB::transaction(function () use ($u, $data, $request) {
            $r = $request ? $this->lock($request, $data['revision']) : new BusinessRequest(['requester_id' => $u->id]);
            abort_unless(! $r->exists || $r->requester_id === $u->id, 403);
            abort_if($r->exists && ! in_array($r->status, ['draft', 'returned'], true), 409, 'فقط پیش‌نویس یا درخواست برگشتی قابل ویرایش است.');
            $this->unit($u, $data['department_id']);
            $kind = $request ? $r->kind : $data['kind'];
            abort_if($kind === 'purchase_order', 409, 'اقلام سفارش خرید فقط از پیشنهاد تأمین‌کننده تولید می‌شوند.');
            $payload = app(RequestPayload::class)->validate($kind, $data['payload']);
            if ($kind === 'maintenance') {
                abort_unless(app(AssetService::class)->visible($u)->whereKey($payload['asset_id'])->exists(), 403);
            }
            if ($r->exists && $r->status === 'returned') {
                $r->generation++;
                $r->approval_policy = null;
                $r->approval_step = 0;
                $r->status = 'draft';
            }
            $r->fill(['kind' => $kind, 'title' => $data['title'], 'department_id' => $data['department_id'], 'payload' => $payload]);
            if ($r->exists) {
                $r->revision++;
            }
            $r->save();
            $this->event($r, $u, 'saved');

            return $r;
        });
    }

    private function policy(BusinessRequest $r): array
    {
        $configured = app(OperationsAccess::class)->config()['approval_policies'][$r->kind] ?? [];
        if (! $configured) {
            throw ValidationException::withMessages(['approval' => 'مسیر تأیید این درخواست هنوز تنظیم نشده است.']);
        }
        $policy = [];
        $ids = [];
        foreach ($configured as $step) {
            if (($step['type'] ?? '') === 'requester_manager') {
                $step = ['type' => 'department', 'id' => $r->department_id];
            }
            $actor = app(ApprovalChainService::class)->resolve($step);
            if ($actor->id === $r->requester_id) {
                throw ValidationException::withMessages(['approval' => 'تأیید درخواست توسط درخواست‌کننده مجاز نیست؛ مسیر متفاوتی در تنظیمات تعیین کنید.']);
            }
            if (in_array($actor->id, $ids, true)) {
                throw ValidationException::withMessages(['approval' => 'مرحله‌های مستقل باید تأییدکننده‌های متفاوت داشته باشند.']);
            }
            $ids[] = $actor->id;
            $step['id'] = (int) $step['id'];
            $step['label'] = $step['type'] === 'department' ? Department::findOrFail($step['id'])->name : $actor->name;
            $policy[] = $step;
        }

        return $policy;
    }

    private function next(BusinessRequest $r, int $step): array
    {
        $entry = $r->approval_policy[$step] ?? null;
        if (! $entry) {
            return ['current_approver_id' => null, 'approval_department_id' => null];
        }
        $actor = app(ApprovalChainService::class)->resolve($entry);

        return ['current_approver_id' => $actor->id, 'approval_department_id' => $entry['type'] === 'department' ? $entry['id'] : null];
    }

    private function notify(User $u, BusinessRequest $r, string $action, string $title): void
    {
        app(OperationsNotices::class)->queue($u, $r, $action, $title);
    }

    public function submit(User $u, BusinessRequest $request, int $revision): void
    {
        DB::transaction(function () use ($u, $request, $revision) {
            $r = $this->lock($request, $revision);
            abort_unless($u->isActive() && $r->requester_id === $u->id, 403);
            abort_unless(in_array($r->status, ['draft', 'returned'], true), 409);
            $this->unit($u, $r->department_id);
            $domain = OperationsAccess::KINDS[$r->kind];
            $id = app(OperationsAccess::class)->config()[$domain]['department_id'] ?? null;
            if (! $id || ! Department::whereKey($id)->where('is_active', true)->exists()) {
                throw ValidationException::withMessages(['approval' => 'واحد مسئول این فرایند هنوز تعیین نشده است.']);
            }
            $payload = app(RequestPayload::class)->validate($r->kind, $r->payload);
            $r->fill(['payload' => $payload, 'approval_policy' => $this->policy($r), 'approval_step' => 0, 'generation' => $r->generation + 1, 'revision' => $r->revision + 1, 'status' => 'submitted', 'submitted_at' => now(), 'approved_at' => null]);
            $r->fill($this->next($r, 0));
            $r->save();
            app(RequestEffects::class)->submitted($r, $u);
            $this->event($r, $u, 'submitted');
            $actor = app(ApprovalChainService::class)->resolve($r->approval_policy[0]);
            $this->notify($actor, $r, 'approval', 'درخواست نیازمند تأیید شما');
        });
    }

    public function decide(User $u, BusinessRequest $request, int $revision, string $decision, ?string $note): void
    {
        abort_unless(in_array($decision, ['approve', 'return', 'reject'], true), 422);
        if ($decision !== 'approve' && ! trim((string) $note)) {
            throw ValidationException::withMessages(['note' => 'برای رد یا برگشت درخواست دلیل بنویسید.']);
        }
        DB::transaction(function () use ($u, $request, $revision, $decision, $note) {
            $r = $this->lock($request, $revision);
            abort_unless($u->isActive() && $r->status === 'submitted' && $u->id !== $r->requester_id, 403);
            $actor = app(ApprovalChainService::class)->resolve($r->approval_policy[$r->approval_step]);
            abort_unless($actor->id === $u->id, 403);
            if ($decision === 'approve') {
                $ids = $r->events()->where('generation', $r->generation)->whereIn('action', ['approved_step', 'approved'])->pluck('actor_id')->all();
                $next = app(ApprovalChainService::class)->approve($r->approval_policy, $r->approval_step, $u, $ids);
                $r->approval_step = $next['next_position'];
                $r->fill($this->next($r, $r->approval_step));
                if ($next['completed']) {
                    $r->status = 'approved';
                    $r->approved_at = now();
                    app(RequestEffects::class)->approved($r, $u);
                }
                $r->revision++;
                $r->save();
                $this->event($r, $u, $next['completed'] ? 'approved' : 'approved_step', $note);
                if ($next['next_actor']) {
                    $this->notify($next['next_actor'], $r, 'approval', 'درخواست نیازمند تأیید شما');
                }
            } else {
                $r->update(['status' => $decision === 'return' ? 'returned' : 'rejected', 'revision' => $r->revision + 1, 'current_approver_id' => null, 'approval_department_id' => null]);
                app(RequestEffects::class)->released($r, $u);
                $this->event($r, $u, $decision === 'return' ? 'returned' : 'rejected', $note);
            }
            $this->notify($r->requester()->firstOrFail(), $r, 'decision', 'وضعیت درخواست شما تغییر کرد');
        });
    }

    public function withdraw(User $u, BusinessRequest $request, int $revision, string $reason): void
    {
        DB::transaction(function () use ($u, $request, $revision, $reason) {
            $r = $this->lock($request, $revision);
            abort_unless($u->isActive() && $r->requester_id === $u->id, 403);
            abort_unless(in_array($r->status, ['draft', 'returned', 'submitted'], true), 409);
            $r->update(['status' => 'withdrawn', 'revision' => $r->revision + 1, 'current_approver_id' => null, 'approval_department_id' => null]);
            app(RequestEffects::class)->released($r, $u);
            $this->event($r, $u, 'withdrawn', $reason);
        });
    }

    public function fulfillPersonnel(User $u, BusinessRequest $request, int $revision, string $reason): void
    {
        DB::transaction(function () use ($u, $request, $revision, $reason) {
            $r = $this->lock($request, $revision);
            abort_unless(app(OperationsAccess::class)->staff($u, 'hr'), 403);
            abort_unless($r->kind === 'personnel' && $r->status === 'approved', 409);
            $r->update(['status' => 'fulfilled', 'fulfilled_at' => now(), 'revision' => $r->revision + 1]);
            $this->event($r, $u, 'fulfilled', $reason);
            $this->notify($r->requester()->firstOrFail(), $r, 'fulfilled', 'درخواست پرسنلی شما انجام شد');
        });
    }
}
