<?php

namespace App\Modules\Operations\Services;

use App\Core\Audit\Services\AuditService;
use App\Core\Departments\Models\Department;
use App\Models\User;
use App\Modules\Notifications\Services\ReminderDeliveryService;
use App\Modules\Operations\Models\AssetCategory;
use App\Modules\Operations\Models\AssetEvent;
use App\Modules\Operations\Models\BusinessRequest;
use App\Modules\Operations\Models\OrganizationAsset;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

final class AssetService
{
    public function visible(User $u): Builder
    {
        $q = OrganizationAsset::query();
        if (! $u->isActive()) {
            return $q->whereRaw('1=0');
        }
        if (app(OperationsAccess::class)->staff($u, 'assets')) {
            return $q;
        }

        return $q->where(fn ($q) => $q->where('assigned_user_id', $u->id)->orWhereIn('department_id', Department::where('is_active', true)->where('manager_id', $u->id)->select('id')));
    }

    public function save(User $u, array $v, ?OrganizationAsset $asset = null): OrganizationAsset
    {
        abort_unless(app(OperationsAccess::class)->staff($u, 'assets'), 403);

        return DB::transaction(function () use ($v, $asset) {
            $row = $asset ? OrganizationAsset::whereKey($asset->id)->lockForUpdate()->firstOrFail() : new OrganizationAsset;
            if ($row->exists) {
                abort_if($row->revision !== (int) $v['revision'], 409);
                abort_if($row->state === 'retired', 409, 'دارایی خارج‌شده از خدمت قابل ویرایش نیست.');
            }abort_unless(AssetCategory::whereKey($v['category_id'])->where('is_active', true)->exists(), 422);
            if (! empty($v['purchased_on']) && ! empty($v['warranty_until']) && $v['warranty_until'] < $v['purchased_on']) {
                throw ValidationException::withMessages(['warranty_until' => 'پایان ضمانت پیش از تاریخ خرید است.']);
            }
            if (OrganizationAsset::where('code', $v['code'])->when($row->exists, fn ($q) => $q->where('id', '!=', $row->id))->exists()) {
                throw ValidationException::withMessages(['code' => 'کد دارایی تکراری است.']);
            }
            $before = $row->exists ? $row->only(['code', 'name', 'category_id', 'serial_number', 'purchased_on', 'warranty_until', 'next_service_on', 'description']) : [];
            $row->fill(collect($v)->except('revision')->all());
            if ($row->exists) {
                $row->revision++;
            }
            $row->save();
            app(AuditService::class)->record('assets.record.saved', $row, $before, $row->only(array_keys($before)));

            return $row;
        });
    }

    public function act(User $u, OrganizationAsset $asset, array $v): void
    {
        abort_unless(app(OperationsAccess::class)->staff($u, 'assets'), 403);
        DB::transaction(function () use ($u, $asset, $v) {
            $row = OrganizationAsset::whereKey($asset->id)->lockForUpdate()->firstOrFail();
            $fingerprint = hash('sha256', json_encode(['asset_id' => $row->id, 'action' => $v['action'], 'request_id' => (int) ($v['request_id'] ?? 0), 'next_service_on' => $v['next_service_on'] ?? null, 'reason' => trim($v['reason'])], JSON_THROW_ON_ERROR));
            $prior = AssetEvent::where('request_key', $v['request_key'])->first();
            if ($prior) {
                abort_unless((int) $prior->asset_id === $row->id && (int) $prior->actor_id === $u->id && $prior->action === $v['action'] && hash_equals($prior->fingerprint, $fingerprint), 409);

                return;
            }abort_if($row->revision !== (int) $v['revision'], 409);
            $before = $row->only(['state', 'assigned_user_id', 'department_id', 'next_service_on']);
            $request = null;
            switch ($v['action']) {
                case 'assign':abort_unless($row->state === 'available', 409, 'دارایی آمادهٔ تحویل نیست.');
                    $request = BusinessRequest::whereKey($v['request_id'] ?? 0)->lockForUpdate()->firstOrFail();
                    abort_unless($request->kind === 'asset' && $request->status === 'approved' && (int) $request->payload['asset_category_id'] === $row->category_id, 409, 'درخواست تخصیص تأییدشده با این دسته تطبیق ندارد.');
                    $recipient = User::whereKey($request->requester_id)->where('status', 'active')->firstOrFail();
                    $unit = Department::whereKey($request->department_id)->where('is_active', true)->firstOrFail();
                    abort_unless($recipient->departments()->where('departments.id', $unit->id)->exists() || $unit->manager_id === $recipient->id, 422, 'تحویل‌گیرنده دیگر عضو واحد درخواست‌کننده نیست.');
                    $row->fill(['state' => 'assigned', 'assigned_user_id' => $recipient->id, 'department_id' => $unit->id]);
                    break;
                case 'return':abort_unless($row->state === 'assigned', 409);
                    $row->fill(['state' => 'available', 'assigned_user_id' => null, 'department_id' => null]);
                    break;
                case 'maintenance_start':abort_unless(in_array($row->state, ['available', 'assigned'], true), 409);
                    if (! empty($v['request_id'])) {
                        $request = BusinessRequest::whereKey($v['request_id'])->lockForUpdate()->firstOrFail();
                        abort_unless($request->kind === 'maintenance' && $request->status === 'approved' && (int) $request->payload['asset_id'] === $row->id, 409);
                    }
                    $row->state = 'maintenance';
                    break;
                case 'maintenance_complete':abort_unless($row->state === 'maintenance', 409);
                    $row->state = $row->assigned_user_id ? 'assigned' : 'available';
                    $row->next_service_on = $v['next_service_on'] ?? null;
                    $start = AssetEvent::where('asset_id', $row->id)->where('action', 'maintenance_start')->latest('id')->first();
                    if ($start?->request_id) {
                        $request = BusinessRequest::whereKey($start->request_id)->lockForUpdate()->firstOrFail();
                        abort_unless($request->status === 'approved', 409);
                    }break;
                case 'retire':abort_unless(app(OperationsAccess::class)->manager($u, 'assets'), 403);
                    abort_unless($row->state === 'available', 409, 'ابتدا دارایی را از تحویل‌گیرنده بازپس بگیرید.');
                    $row->state = 'retired';
                    break;
                default:abort(422);
            }
            $row->revision++;
            $row->save();
            AssetEvent::create(['asset_id' => $row->id, 'actor_id' => $u->id, 'request_id' => $request?->id, 'request_key' => $v['request_key'], 'action' => $v['action'], 'fingerprint' => $fingerprint, 'before' => $before, 'after' => $row->only(array_keys($before)), 'reason' => $v['reason'], 'created_at' => now()]);
            if ($request && $v['action'] !== 'maintenance_start') {
                $request->update(['status' => 'fulfilled', 'fulfilled_at' => now(), 'revision' => $request->revision + 1]);
                $request->events()->create(['actor_id' => $u->id, 'generation' => $request->generation, 'action' => 'fulfilled', 'note' => $v['reason'], 'created_at' => now()]);
            }app(AuditService::class)->record('assets.'.$v['action'], $row, $before, $row->only(array_keys($before)), ['reason' => $v['reason']]);
        });
    }

    public function reminders(): int
    {
        if (! Schema::hasTable('organization_assets')) {
            return 0;
        }
        $recipients = User::where('status', 'active')->get()->filter(fn ($u) => app(OperationsAccess::class)->staff($u, 'assets'));
        $sent = 0;
        OrganizationAsset::whereIn('state', ['available', 'assigned'])->whereNotNull('next_service_on')->where('next_service_on', '<=', now('Asia/Tehran')->toDateString())->orderBy('id')->chunkById(100, function ($assets) use ($recipients, &$sent) {
            foreach ($assets as $asset) {
                foreach ($recipients as $u) {
                    if (app(OperationsAccess::class)->staff($u, 'assets')) {
                        $sent += (int) app(ReminderDeliveryService::class)->sendOnce($u, 'asset-service:'.$asset->id.':'.$asset->next_service_on, ['type' => 'asset_service', 'title' => 'موعد سرویس دارایی', 'message' => 'موعد سرویس یک دارایی رسیده است؛ پرونده را بررسی کنید.', 'url' => route('operations.assets.show', $asset, false)]);
                    }
                }
            }
        });

        return $sent;
    }
}
