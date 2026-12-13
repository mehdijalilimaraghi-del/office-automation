<?php

namespace App\Modules\Intelligence\Services;

use App\Models\User;
use App\Modules\Intelligence\Models\AutomationEvent;
use App\Modules\Intelligence\Models\AutomationRule;
use App\Modules\Intelligence\Models\AutomationRun;
use App\Modules\Intelligence\Models\SlaCase;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

final class AutomationEvents
{
    private int $depth = 0;

    public function withinChain(int $depth, callable $action): mixed
    {
        if ($depth > 8) {
            throw new \DomainException('automation_chain_limit');
        }
        $previous = $this->depth;
        $this->depth = $depth;
        try {
            return $action();
        } finally {
            $this->depth = $previous;
        }
    }

    public const EVENTS = ['task.completed' => 'task', 'letter.registered' => 'letter', 'request.approved' => 'request', 'sales_document.approved' => 'sales_document'];

    public function capture(string $name, string $type, Model $source, array $metadata = []): ?AutomationEvent
    {
        if (! Schema::hasTable('automation_events')) {
            return null;
        }abort_unless((self::EVENTS[$name] ?? null) === $type || $name === 'sla.exceeded', 422);
        $expected = app(SourceCatalog::class)->definition($type)[0];
        abort_unless($source instanceof $expected, 422);
        $safe = array_intersect_key($metadata, array_flip(['sla_case_id', 'generation']));

        return AutomationEvent::create(['event_key' => (string) Str::uuid(), 'name' => $name, 'source_type' => $type, 'source_id' => $source->id, 'actor_id' => auth()->id(), 'depth' => $this->depth, 'metadata' => $safe, 'created_at' => now('UTC')]);
    }

    public function fanout(): int
    {
        if (! Schema::hasTable('automation_events')) {
            return 0;
        }$created = 0;
        foreach (AutomationEvent::whereNull('processed_at')->orderBy('id')->limit(100)->get() as $item) {
            $created += DB::transaction(function () use ($item) {
                $event = AutomationEvent::whereKey($item->id)->lockForUpdate()->first();
                if (! $event || $event->processed_at) {
                    return 0;
                }$count = 0;
                $catalog = app(SourceCatalog::class);
                foreach (AutomationRule::where('is_active', true)->where('event_name', $event->name)->where('source_type', $event->source_type)->orderBy('id')->get() as $rule) {
                    if ($event->depth >= 8 || $rule->effective_at > $event->created_at) {
                        continue;
                    }$owner = User::find($rule->owner_id);
                    $source = $catalog->find($event->source_type, $event->source_id);
                    if (! $owner || ! $source || ! $this->current($event, $source) || ! $catalog->canConfigure($owner) || ! $catalog->view($owner, $event->source_type, $event->source_id) || ($rule->department_id && $catalog->department($event->source_type, $source) !== $rule->department_id)) {
                        continue;
                    }$run = AutomationRun::firstOrCreate(['rule_id' => $rule->id, 'event_id' => $event->id], ['rule_revision' => $rule->revision, 'snapshot' => ['action' => $rule->action, 'configuration' => $rule->configuration], 'status' => 'pending', 'attempts' => 0, 'next_at' => now('UTC')]);
                    $count += (int) $run->wasRecentlyCreated;
                }$event->update(['processed_at' => now('UTC')]);

                return $count;
            });
        }

        return $created;
    }

    public function current(AutomationEvent $event, Model $source): bool
    {
        return match ($event->name) {
            'task.completed' => $source->status === 'completed','letter.registered' => $source->status === 'registered' && $source->registered_at !== null,'request.approved' => in_array($source->status, ['approved', 'fulfilled'], true),'sales_document.approved' => in_array($source->status, ['approved', 'converted'], true),'sla.exceeded' => ! app(SourceCatalog::class)->terminal($event->source_type, $source) && SlaCase::whereKey($event->metadata['sla_case_id'] ?? 0)->where('source_type', $event->source_type)->where('source_id', $source->id)->whereIn('status', ['overdue', 'escalated'])->exists(),default => false
        };
    }
}
