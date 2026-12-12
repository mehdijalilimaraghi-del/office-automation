<?php

namespace App\Modules\Sales\Services;

use App\Core\Audit\Services\AuditService;
use App\Core\Departments\Models\Department;
use App\Models\User;
use App\Modules\Sales\Models\SalesSetting;
use App\Modules\Workflows\Services\ApprovalChainService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class SalesSettingsService
{
    public function save(array $data, User $actor): void
    {
        abort_unless(app(SalesAccess::class)->admin($actor), 403);
        Validator::make($data, ['revision' => 'required|integer|min:1', 'department_id' => 'required|integer|exists:departments,id', 'delegates' => 'present|array|max:100', 'delegates.*' => 'integer|distinct|exists:users,id', 'currency' => 'required|in:IRR,IRT', 'pricing_mode' => 'required|in:manual,catalog', 'allow_price_override' => 'required|boolean', 'rounding' => 'required|in:half_up,floor', 'approvals' => 'required|array:quotation,invoice', 'approvals.quotation' => 'required|array:mode,user_id,department_ids', 'approvals.invoice' => 'required|array:mode,user_id,department_ids', 'approvals.*.mode' => 'required|in:one,two', 'approvals.*.user_id' => 'nullable|integer|exists:users,id', 'approvals.*.department_ids' => 'nullable|array|max:2', 'approvals.*.department_ids.*' => 'nullable|integer|exists:departments,id'])->validate();
        $data = array_intersect_key($data, array_flip(['revision', 'department_id', 'delegates', 'currency', 'pricing_mode', 'allow_price_override', 'rounding', 'approvals']));
        $data['allow_price_override'] = (bool) $data['allow_price_override'];
        $dept = Department::where('is_active', true)->findOrFail($data['department_id']);
        foreach ($data['delegates'] as $id) {
            $u = User::findOrFail($id);
            if (! $u->isActive() || ! $u->departments()->where('departments.id', $dept->id)->exists()) {
                throw ValidationException::withMessages(['delegates' => 'مسئول فروش باید عضو فعال واحد فروش باشد.']);
            }
        }
        foreach (['quotation', 'invoice'] as $kind) {
            $this->steps($data['approvals'][$kind], $kind);
        }
        DB::transaction(function () use ($data) {
            $row = SalesSetting::lockForUpdate()->findOrFail(1);
            abort_if($row->revision !== (int) $data['revision'], 409, 'تنظیمات تغییر کرده است؛ صفحه را تازه‌سازی کنید.');
            $old = $row->configuration;
            unset($data['revision']);
            $data['department_id'] = (int) $data['department_id'];
            $data['delegates'] = array_map('intval', $data['delegates']);
            $row->update(['configuration' => $data, 'revision' => $row->revision + 1]);
            app(AuditService::class)->record('sales.settings.updated', $row, $old, $data);
        });
    }

    public function steps(array $policy, string $kind): array
    {
        $field = 'approvals.'.$kind;
        $mode = $policy['mode'] ?? '';
        if ($mode === 'one') {
            $id = $policy['user_id'] ?? null;
            $u = $id ? User::operational()->find($id) : null;
            if (! $u || ! $u->isActive()) {
                throw ValidationException::withMessages([$field => 'تأییدکنندهٔ فعال را انتخاب کنید.']);
            }

            return [['type' => 'user', 'id' => (int) $u->id, 'label' => $u->name]];
        }
        $ids = $policy['department_ids'] ?? [];
        if ($mode !== 'two' || count($ids) !== 2 || count(array_unique($ids)) !== 2) {
            throw ValidationException::withMessages([$field => 'دو واحد متفاوت را به ترتیب تأیید اولیه و نهایی انتخاب کنید.']);
        }
        $out = [];
        $managers = [];
        foreach ($ids as $id) {
            $d = Department::where('is_active', true)->find($id);
            $u = $d?->manager;
            if (! $d || ! $u || ! $u->isActive()) {
                throw ValidationException::withMessages([$field => 'هر دو واحد باید مدیر فعال داشته باشند.']);
            }$managers[] = $u->id;
            $out[] = ['type' => 'department', 'id' => $d->id, 'label' => $d->name];
        }
        if (count(array_unique($managers)) !== 2) {
            throw ValidationException::withMessages([$field => 'تأیید اولیه و نهایی باید توسط دو مدیر متفاوت انجام شود.']);
        }

        return $out;
    }

    public function actor(array $step): User
    {
        return app(ApprovalChainService::class)->resolve($step);
    }
}
