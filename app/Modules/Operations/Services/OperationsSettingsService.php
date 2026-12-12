<?php

namespace App\Modules\Operations\Services;

use App\Core\Audit\Services\AuditService;
use App\Core\Departments\Models\Department;
use App\Models\User;
use App\Modules\Operations\Models\OperationsSetting;
use App\Modules\Workflows\Services\ApprovalChainService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class OperationsSettingsService
{
    public function save(User $u, array $data): void
    {
        abort_unless($u->isActive() && $u->hasPermission('settings.manage'), 403);
        DB::transaction(function () use ($data) {
            $setting = OperationsSetting::whereKey(1)->lockForUpdate()->firstOrFail();
            abort_if($setting->revision !== (int) $data['revision'], 409);
            $c = $setting->configuration;
            foreach (OperationsAccess::DOMAINS as $domain) {
                $v = $data[$domain];
                $id = $v['department_id'] ?? null;
                $delegates = array_map('intval', $v['delegates']);
                if ($id) {
                    $unit = Department::where('is_active', true)->find($id);
                    if (! $unit || ! $unit->manager || ! $unit->manager->isActive()) {
                        throw ValidationException::withMessages([$domain.'.department_id' => 'واحد مسئول باید مدیر فعال داشته باشد.']);
                    }
                    foreach ($delegates as $person) {
                        if (! User::operational()->whereKey($person)->where('status', 'active')->whereHas('departments', fn ($q) => $q->where('departments.id', $id))->exists()) {
                            throw ValidationException::withMessages([$domain.'.delegates' => 'مسئولان باید عضو فعال همین واحد باشند.']);
                        }
                    }
                } elseif ($delegates) {
                    throw ValidationException::withMessages([$domain.'.delegates' => 'ابتدا واحد مسئول را انتخاب کنید.']);
                }
                $c[$domain] = ['department_id' => $id ? (int) $id : null, 'delegates' => array_values(array_unique($delegates))];
            }
            foreach ($data['approval_policies'] as $kind => $steps) {
                if (! array_key_exists($kind, OperationsAccess::KINDS)) {
                    throw ValidationException::withMessages(['approval_policies' => 'نوع درخواست نامعتبر است.']);
                }
                foreach ($steps as $step) {
                    if (($step['type'] ?? '') === 'requester_manager') {
                        continue;
                    }app(ApprovalChainService::class)->resolve($step);
                }
            }
            $c['approval_policies'] = $data['approval_policies'];
            $setting->update(['configuration' => $c, 'revision' => $setting->revision + 1]);
            app(AuditService::class)->record('operations.settings.updated', $setting, null, ['revision' => $setting->revision]);
        });
    }

    public function delegates(User $u, string $domain, array $ids, int $revision): void
    {
        abort_unless(app(OperationsAccess::class)->manager($u, $domain), 403);
        DB::transaction(function () use ($u, $domain, $ids, $revision) {
            $s = OperationsSetting::whereKey(1)->lockForUpdate()->firstOrFail();
            abort_if($s->revision !== $revision, 409);
            abort_unless(app(OperationsAccess::class)->manager($u, $domain), 403);
            $c = $s->configuration;
            $unit = $c[$domain]['department_id'];
            $ids = array_values(array_unique(array_map('intval', $ids)));
            if (User::operational()->where('status', 'active')->whereIn('id', $ids)->whereHas('departments', fn ($q) => $q->where('departments.id', $unit))->count() !== count($ids)) {
                throw ValidationException::withMessages(['delegates' => 'فقط اعضای فعال همین واحد قابل انتخاب هستند.']);
            }
            $c[$domain]['delegates'] = $ids;
            $s->update(['configuration' => $c, 'revision' => $s->revision + 1]);
            app(AuditService::class)->record('operations.delegates.updated', $s, null, ['domain' => $domain, 'delegate_ids' => $ids]);
        });
    }
}
