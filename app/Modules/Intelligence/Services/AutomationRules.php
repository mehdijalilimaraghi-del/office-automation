<?php

namespace App\Modules\Intelligence\Services;

use App\Core\Audit\Services\AuditService;
use App\Models\User;
use App\Modules\Intelligence\Models\AutomationRule;
use App\Modules\Intelligence\Models\AutomationRun;
use App\Modules\Tasks\Models\Task;
use App\Modules\Tasks\Services\TaskTemplateService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class AutomationRules
{
    public function save(User $u, array $v, ?AutomationRule $rule = null): AutomationRule
    {
        abort_unless(app(SourceCatalog::class)->canConfigure($u), 403);

        return DB::transaction(function () use ($u, $v, $rule) {
            User::whereKey($u->id)->lockForUpdate()->firstOrFail();
            $row = $rule ? AutomationRule::whereKey($rule->id)->lockForUpdate()->firstOrFail() : new AutomationRule(['owner_id' => $u->id]);
            abort_unless($row->owner_id === $u->id, 403);
            if ($row->exists) {
                abort_if($row->revision !== (int) $v['revision'], 409);
            } elseif (AutomationRule::where('owner_id', $u->id)->count() >= 100) {
                throw ValidationException::withMessages(['name' => 'حداکثر ۱۰۰ قاعده برای هر مسئول قابل تعریف است.']);
            }$expected = AutomationEvents::EVENTS[$v['event_name']] ?? null;
            if (($expected !== $v['source_type'] && $v['event_name'] !== 'sla.exceeded') || ! in_array($v['source_type'], SourceCatalog::TYPES, true)) {
                throw ValidationException::withMessages(['event_name' => 'رویداد با منبع انتخاب‌شده سازگار نیست.']);
            }$config = [];
            if ($v['action'] === 'notify') {
                if (! in_array($v['configuration']['recipient'] ?? '', ['owner', 'manager', 'current_approver'], true)) {
                    throw ValidationException::withMessages(['configuration.recipient' => 'مقصد اعلان را انتخاب کنید.']);
                }$config = ['recipient' => $v['configuration']['recipient']];
            } elseif ($v['action'] === 'create_task') {
                $template = Task::findOrFail($v['configuration']['template_task_id'] ?? 0);
                $config = ['template_task_id' => $template->id, 'snapshot' => app(TaskTemplateService::class)->snapshot($u, $template)];
            } elseif ($v['action'] === 'integration') {
                abort_unless($u->hasPermission('settings.manage'), 403);
                $config = ['provider_id' => (int) ($v['configuration']['provider_id'] ?? 0)];
                app(IntegrationGateway::class)->assertAvailable($u, $config['provider_id']);
            } else {
                abort(422);
            }$row->fill(collect($v)->except(['revision', 'configuration'])->all());
            $row->configuration = $config;
            $row->effective_at = now('UTC');
            if ($row->exists) {
                $row->revision++;
            }$row->save();
            app(AuditService::class)->record('intelligence.rule.saved', $row, null, ['revision' => $row->revision, 'action' => $row->action, 'is_active' => $row->is_active]);

            return $row;
        });
    }

    public function retry(User $u, AutomationRun $run): void
    {
        DB::transaction(function () use ($u, $run) {
            $r = AutomationRun::whereKey($run->id)->lockForUpdate()->firstOrFail();
            $rule = AutomationRule::findOrFail($r->rule_id);
            abort_unless($rule->owner_id === $u->id && app(SourceCatalog::class)->canConfigure($u), 403);
            abort_unless($rule->is_active && $rule->revision === $r->rule_revision && in_array($r->status, ['failed', 'retry'], true) && $r->attempts < 10, 409);
            $r->update(['status' => 'pending', 'next_at' => now('UTC'), 'finished_at' => null, 'error_code' => null]);
            app(AuditService::class)->record('intelligence.run.retry', $r);
        });
    }
}
