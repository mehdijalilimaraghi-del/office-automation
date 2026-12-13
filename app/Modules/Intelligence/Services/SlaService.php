<?php

namespace App\Modules\Intelligence\Services;

use App\Core\Audit\Services\AuditService;
use App\Models\User;
use App\Modules\Intelligence\Models\IntelligenceSetting;
use App\Modules\Intelligence\Models\SlaCase;
use App\Modules\Intelligence\Models\SlaPolicy;
use App\Modules\Notifications\Services\ReminderDeliveryService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

final class SlaService
{
    public function save(User $u, array $v, ?SlaPolicy $policy = null): SlaPolicy
    {
        abort_unless(app(SourceCatalog::class)->canConfigure($u), 403);

        return DB::transaction(function () use ($u, $v, $policy) {
            IntelligenceSetting::whereKey(1)->lockForUpdate()->firstOrFail();
            if (! $policy && SlaPolicy::where('owner_id', $u->id)->count() >= 100) {
                throw ValidationException::withMessages(['name' => 'حداکثر ۱۰۰ سیاست برای هر مسئول قابل تعریف است.']);
            }
            $row = $policy ? SlaPolicy::whereKey($policy->id)->lockForUpdate()->firstOrFail() : new SlaPolicy(['owner_id' => $u->id]);
            abort_unless($row->owner_id === $u->id, 403);
            if ($row->exists) {
                abort_if($row->revision !== (int) $v['revision'], 409);
            }$catalog = app(SourceCatalog::class);
            if (! in_array($v['source_type'], ['task', 'letter', 'request', 'sales_document'], true) || ! in_array($v['basis'], $catalog->definition($v['source_type'])[4], true) || array_diff($v['statuses'], $catalog->openStatuses($v['source_type']))) {
                throw ValidationException::withMessages(['statuses' => 'نوع منبع، وضعیت‌ها یا مبنای مهلت معتبر نیست.']);
            }$row->fill(collect($v)->except('revision')->all());
            $row->scan_after_id = 0;
            if ($row->exists) {
                $row->revision++;
            }$row->save();
            app(AuditService::class)->record('intelligence.sla.saved', $row, null, ['revision' => $row->revision, 'is_active' => $row->is_active]);

            return $row;
        });
    }

    private function token(SlaPolicy $policy, $source, CarbonImmutable $basis): string
    {
        return hash('sha256', $policy->revision.':'.$source->id.':'.$basis->format('Y-m-d H:i:s.u'));
    }

    public function dispatch(): int
    {
        if (! Schema::hasTable('sla_policies')) {
            return 0;
        }$sent = 0;
        $catalog = app(SourceCatalog::class);
        foreach (SlaPolicy::where('is_active', true)->orderBy('id')->get() as $item) {
            $owner = User::find($item->owner_id);
            if (! $owner || ! $catalog->canConfigure($owner)) {
                SlaCase::where('policy_id', $item->id)->whereNotIn('status', ['resolved', 'superseded'])->update(['status' => 'suspended', 'error_code' => 'authorization_revoked', 'checked_at' => now('UTC')]);

                continue;
            }$query = $catalog->query($owner, $item->source_type);
            $field = $catalog->definition($item->source_type)[2];
            $query->where(function ($q) use ($item, $field) {
                $states = array_values(array_diff($item->statuses, ['unspecified']));
                $q->whereIn($field, $states);
                if (in_array('unspecified', $item->statuses, true)) {
                    $q->orWhereNull($field);
                }
            })->where('id', '>', (int) $item->scan_after_id)->orderBy('id');
            $batch = $query->limit(200)->get();
            foreach ($batch as $source) {
                if ($catalog->terminal($item->source_type, $source) || ($item->department_id && $catalog->department($item->source_type, $source) !== $item->department_id)) {
                    continue;
                }$basis = $catalog->date($item->source_type, $source, $item->basis);
                if (! $basis) {
                    continue;
                }$fingerprint = $this->token($item, $source, $basis);
                DB::transaction(function () use ($item, $source, $basis, $fingerprint) {
                    $policy = SlaPolicy::whereKey($item->id)->lockForUpdate()->first();
                    if (! $policy || ! $policy->is_active || $policy->revision !== $item->revision) {
                        return;
                    }$case = SlaCase::firstOrCreate(['policy_id' => $policy->id, 'fingerprint' => $fingerprint], ['policy_revision' => $policy->revision, 'source_type' => $policy->source_type, 'source_id' => $source->id, 'due_at' => $basis->addMinutes($policy->duration_minutes), 'status' => 'open', 'checked_at' => now('UTC')]);
                    if (in_array($case->status, ['resolved', 'suspended', 'superseded'], true)) {
                        $case->update(['status' => 'open', 'error_code' => null, 'checked_at' => now('UTC')]);
                    }
                });
            }SlaPolicy::whereKey($item->id)->where('revision', $item->revision)->update(['scan_after_id' => $batch->count() === 200 ? (int) $batch->last()->id : 0]);
        }
        foreach (SlaCase::whereIn('status', ['open', 'overdue', 'escalated', 'suspended'])->orderByRaw('CASE WHEN due_at <= ? THEN 0 ELSE 1 END', [now('UTC')])->orderBy('checked_at')->limit(500)->get() as $item) {
            $sent += DB::transaction(function () use ($item, $catalog) {
                $policy = SlaPolicy::whereKey($item->policy_id)->lockForUpdate()->first();
                $case = SlaCase::whereKey($item->id)->lockForUpdate()->first();
                if (! $case || ! in_array($case->status, ['open', 'overdue', 'escalated', 'suspended'], true)) {
                    return 0;
                }$policy = SlaPolicy::find($case->policy_id);
                $owner = $policy ? User::find($policy->owner_id) : null;
                if (! $policy || ! $policy->is_active || $policy->revision !== $case->policy_revision) {
                    $case->update(['status' => 'superseded', 'checked_at' => now('UTC')]);

                    return 0;
                }if (! $owner || ! $catalog->canConfigure($owner) || ! $catalog->view($owner, $case->source_type, $case->source_id)) {
                    $case->update(['status' => 'suspended', 'error_code' => 'authorization_revoked', 'checked_at' => now('UTC')]);

                    return 0;
                }$source = $catalog->find($case->source_type, $case->source_id);
                $field = $catalog->definition($case->source_type)[2];
                $basis = $source ? $catalog->date($case->source_type, $source, $policy->basis) : null;
                if (! $source || $catalog->terminal($case->source_type, $source) || ! in_array($source->$field ?? 'unspecified', $policy->statuses, true) || ($policy->department_id && $catalog->department($case->source_type, $source) !== $policy->department_id)) {
                    $case->update(['status' => 'resolved', 'error_code' => null, 'checked_at' => now('UTC')]);

                    return 0;
                }if (! $basis || ! hash_equals($case->fingerprint, $this->token($policy, $source, $basis))) {
                    $case->update(['status' => 'superseded', 'checked_at' => now('UTC')]);

                    return 0;
                }$count = 0;
                $now = CarbonImmutable::now('UTC');
                $changes = ['checked_at' => $now, 'error_code' => null];
                if ($case->due_at <= $now) {
                    $changes['status'] = 'overdue';
                    $mode = $policy->warning_recipient;
                    $stage = 'warning';
                    if ($case->due_at->addMinutes($policy->escalation_minutes) <= $now) {
                        $mode = $policy->escalation_recipient;
                        $stage = 'escalation';
                    }$recipients = $catalog->recipients($case->source_type, $source, $mode);
                    foreach ($recipients as $recipient) {
                        $count += (int) app(ReminderDeliveryService::class)->sendOnce($recipient, 'sla:'.$case->id.':'.$stage, ['type' => 'sla_'.$stage, 'title' => $stage === 'escalation' ? 'ارجاع تأخیر در انجام کار' : 'مهلت پاسخ‌گویی گذشته است', 'message' => 'برای مشاهدهٔ جزئیات و پیگیری، مورد را باز کنید.', 'url' => $catalog->url($case->source_type, $source)]);
                    }if (! $recipients) {
                        $changes['error_code'] = 'recipient_unavailable';
                    } else {
                        if ($stage === 'escalation') {
                            $changes['status'] = 'escalated';
                            $changes['escalated_at'] = $case->escalated_at ?? $now;
                            if (! $case->escalated_at) {
                                app(AutomationEvents::class)->capture('sla.exceeded', $case->source_type, $source, ['sla_case_id' => $case->id]);
                            }
                        } else {
                            $changes['warned_at'] = $case->warned_at ?? $now;
                        }
                    }
                } else {
                    $changes['status'] = 'open';
                }$case->update($changes);

                return $count;
            });
        }

        return $sent;
    }
}
