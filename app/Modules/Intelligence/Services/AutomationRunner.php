<?php

namespace App\Modules\Intelligence\Services;

use App\Core\Audit\Services\AuditService;
use App\Models\User;
use App\Modules\Intelligence\Models\AutomationEvent;
use App\Modules\Intelligence\Models\AutomationRule;
use App\Modules\Intelligence\Models\AutomationRun;
use App\Modules\Notifications\Services\ReminderDeliveryService;
use App\Modules\Tasks\Models\Task;
use App\Modules\Tasks\Services\TaskTemplateService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class AutomationRunner
{
    public function dispatch(): int
    {
        if (! Schema::hasTable('automation_runs')) {
            return 0;
        }app(AutomationEvents::class)->fanout();
        $done = 0;
        foreach (AutomationRun::whereIn('status', ['pending', 'retry'])->where('next_at', '<=', now('UTC'))->orderBy('id')->limit(50)->get() as $item) {
            try {
                $done += DB::transaction(function () use ($item) {
                    $run = AutomationRun::whereKey($item->id)->lockForUpdate()->first();
                    if (! $run || ! in_array($run->status, ['pending', 'retry'], true) || $run->next_at->isFuture()) {
                        return 0;
                    }$rule = AutomationRule::find($run->rule_id);
                    $event = AutomationEvent::find($run->event_id);
                    $owner = $rule ? User::find($rule->owner_id) : null;
                    $catalog = app(SourceCatalog::class);
                    $source = $event ? $catalog->find($event->source_type, $event->source_id) : null;
                    if (! $rule || ! $rule->is_active || $rule->revision !== $run->rule_revision || ! $owner || ! $catalog->canConfigure($owner) || ! $source || ! $catalog->view($owner, $event->source_type, $event->source_id) || ! app(AutomationEvents::class)->current($event, $source) || ($rule->department_id && $catalog->department($event->source_type, $source) !== $rule->department_id)) {
                        $run->update(['status' => 'cancelled', 'error_code' => 'authorization_or_rule_changed', 'finished_at' => now('UTC')]);

                        return 0;
                    }$run->increment('attempts');
                    $action = $run->snapshot['action'];
                    $config = $run->snapshot['configuration'];
                    $output = ['output_type' => null, 'output_id' => null];
                    if ($action === 'notify') {
                        $recipients = $catalog->recipients($event->source_type, $source, $config['recipient']);
                        if (! $recipients) {
                            throw new \DomainException('recipient_unavailable');
                        }foreach ($recipients as $recipient) {
                            app(ReminderDeliveryService::class)->sendOnce($recipient, 'automation-run:'.$run->id, ['type' => 'automation_notice', 'title' => 'پیگیری خودکار سازمانی', 'message' => 'یک رویداد نیازمند پیگیری شماست؛ مورد را باز کنید.', 'url' => $catalog->url($event->source_type, $source)]);
                        }
                    } elseif ($action === 'create_task') {
                        $template = Task::find($config['template_task_id']);
                        if (! $template) {
                            throw new \DomainException('template_unavailable');
                        }$task = app(AutomationEvents::class)->withinChain($event->depth + 1, fn () => app(TaskTemplateService::class)->create($owner, $template, $config['snapshot'], CarbonImmutable::now('UTC')));
                        $output = ['output_type' => 'task', 'output_id' => $task->id];
                    } elseif ($action === 'integration') {
                        $job = app(IntegrationGateway::class)->queue($owner, $config['provider_id'], 'automation:'.$run->id, ['event' => $event->name, 'source_type' => $event->source_type, 'source_id' => $event->source_id]);
                        $output = ['output_type' => 'integration_job', 'output_id' => $job->id];
                    } else {
                        throw new \DomainException('action_unavailable');
                    }$run->update(['status' => 'completed', 'finished_at' => now('UTC'), 'error_code' => null, ...$output]);
                    app(AuditService::class)->record('intelligence.run.completed', $run, null, $output, ['execution_owner_id' => $owner->id, 'event_id' => $event->id, 'rule_revision' => $rule->revision]);

                    return 1;
                });
            } catch (HttpException|ValidationException|\InvalidArgumentException|\DomainException $e) {
                $this->failed($item->id, false, 'validation_or_authorization_changed');
            } catch (\Throwable $e) {
                $this->failed($item->id, true, 'execution_failed');
                Log::warning('Automation execution deferred', ['run_id' => $item->id, 'exception_class' => $e::class]);
            }
        }

        return $done;
    }

    private function failed(int $id, bool $retry, string $code): void
    {
        DB::transaction(function () use ($id, $retry, $code) {
            $run = AutomationRun::whereKey($id)->lockForUpdate()->first();
            if (! $run || ! in_array($run->status, ['pending', 'retry'], true)) {
                return;
            }$attempt = $run->attempts + 1;
            $again = $retry && $attempt < 5;
            $run->update(['status' => $again ? 'retry' : 'failed', 'attempts' => $attempt, 'error_code' => $code, 'next_at' => now('UTC')->addSeconds([60, 300, 900, 3600][$attempt - 1] ?? 3600), 'finished_at' => $again ? null : now('UTC')]);
        });
    }
}
