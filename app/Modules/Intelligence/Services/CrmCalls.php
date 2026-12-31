<?php

namespace App\Modules\Intelligence\Services;

use App\Core\Audit\Services\AuditService;
use App\Core\ExternalParties\Services\PhoneIdentityService;
use App\Models\User;
use App\Modules\Intelligence\Models\CrmCallLink;
use App\Modules\Intelligence\Models\IntelligenceSetting;
use App\Modules\Sales\Models\Customer;
use App\Modules\Sales\Services\SalesAccess;
use App\Modules\Tasks\Models\Task;
use App\Modules\Telephony\Models\CallRecord;
use App\Modules\Telephony\Services\TelephonyAccessService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use App\Shared\Support\RequestSchema;

final class CrmCalls
{
    public function enabled(): bool
    {
        return config('telephony.enabled', false) && RequestSchema::hasTable('intelligence_settings') && RequestSchema::hasTable('crm_call_links') && (bool) (IntelligenceSetting::find(1)?->configuration['pbx_crm_enabled'] ?? false);
    }

    private function matches(iterable $calls): array
    {
        $phones = app(PhoneIdentityService::class);
        $wanted = [];
        $readable = [];
        foreach ($calls as $call) {
            if ($call->direction === 'internal') {
                continue;
            }$number = $phones->normalize($call->direction === 'incoming' ? $call->caller_number : $call->dialed_number);
            if ($number) {
                $wanted[$number] = true;
                $readable[$call->id] = $number;
            }
        }
        if (! $wanted) {
            return [];
        }
        $identities = [];
        foreach ($phones->entries() as $entry) {
            if (isset($wanted[$entry['normalized']])) {
                $identities[$entry['normalized']][] = $entry;
            }
        }
        $organizationIds = [];
        $contactIds = [];
        foreach ($identities as $rows) {
            foreach ($rows as $entry) {
                if ($entry['kind'] === 'organization') {
                    $organizationIds[] = $entry['id'];
                } else {
                    $contactIds[] = $entry['id'];
                }
            }
        }
        // Match across all active customers before checking visibility: a hidden duplicate
        // must not cause us to guess the visible customer.
        if (count(array_unique($organizationIds)) + count(array_unique($contactIds)) > 1000) {
            return [];
        }
        $customers = Customer::where('is_active', true)->where(function ($q) use ($organizationIds, $contactIds) {
            $q->whereIn('external_organization_id', array_unique($organizationIds))->orWhereIn('external_contact_id', array_unique($contactIds));
        })->get();
        $out = [];
        foreach ($readable as $callId => $number) {
            $matches = [];
            foreach ($identities[$number] ?? [] as $entry) {
                foreach ($customers as $customer) {
                    if (($entry['kind'] === 'organization' && $customer->external_organization_id === $entry['id']) || ($entry['kind'] === 'contact' && $customer->external_contact_id === $entry['id'])) {
                        $matches[$customer->id] = $customer;
                    }
                }
            }if (count($matches) !== 1) {
                continue;
            }$customer = reset($matches);
            $out[$callId] = $customer;
        }

        return $out;
    }

    public function remember(CallRecord $call): void
    {
        if (! $this->enabled() || $call->direction === 'internal') {
            return;
        }
        $customer = $this->matches([$call])[$call->id] ?? null;
        CrmCallLink::firstOrCreate(['call_id' => $call->id], ['customer_id' => $customer?->id, 'match_status' => $customer ? 'unique_at_capture' : 'unmatched_at_capture']);
    }

    public function reconcile(): int
    {
        if (! $this->enabled()) {
            return 0;
        }$done = 0;
        foreach (CallRecord::where('direction', '<>', 'internal')->whereNotIn('id', CrmCallLink::select('call_id'))->orderBy('id')->limit(50)->get() as $call) {
            $this->remember($call);
            $done++;
        }

        return $done;
    }

    public function projection(User $user, iterable $calls): array
    {
        if (! $this->enabled() || ! app(SalesAccess::class)->staff($user)) {
            return [];
        }
        $calls = collect($calls);
        $allowed = app(TelephonyAccessService::class)->scope(CallRecord::whereIn('id', $calls->pluck('id')->all()), $user)->pluck('id')->all();
        $readable = $calls->filter(fn ($call) => in_array($call->id, $allowed, true))->keyBy('id')->all();
        $links = CrmCallLink::whereIn('call_id', array_keys($readable))->get()->keyBy('call_id');
        $unlinked = array_filter($readable, fn ($call) => ! isset($links[$call->id]));
        $matches = $this->matches($unlinked);
        $out = [];
        $customers = Customer::whereIn('id', $links->pluck('customer_id')->filter()->all())->where('is_active', true)->get()->keyBy('id');
        $customerIds = array_unique(array_merge(array_keys($customers->all()), array_map(fn ($c) => $c->id, $matches)));
        $customerAccess = app(SalesAccess::class)->customers($user)->whereIn('id', $customerIds)->pluck('id')->all();
        foreach ($readable as $id => $call) {
            $customer = isset($links[$id]) ? ($customers[$links[$id]->customer_id] ?? null) : ($matches[$id] ?? null);
            if ($customer && in_array($customer->id, $customerAccess, true)) {
                $out[$id] = ['id' => $customer->id, 'name' => $customer->name, 'url' => route('sales.customers.show', $customer->id, false)];
            }
        }

        return $out;
    }

    public function history(User $user, Customer $customer): array
    {
        if (! $this->enabled() || ! app(SalesAccess::class)->customer($user, $customer)) {
            return [];
        }

        return app(TelephonyAccessService::class)->scope(CallRecord::whereIn('id', CrmCallLink::where('customer_id', $customer->id)->select('call_id')), $user)->latest('started_at')->limit(25)->get()->map(fn ($call) => ['id' => $call->id, 'direction' => $call->direction, 'result' => $call->result, 'started_at' => $call->started_at->toIso8601String(), 'number' => app(PhoneIdentityService::class)->displayNumber($call->direction === 'incoming' ? $call->caller_number : $call->dialed_number), 'url' => route('telephony.calls.index', ['record_id' => $call->id], false)])->all();
    }

    public function lookupMany(User $user, array $numbers): array
    {
        $access = app(SalesAccess::class);
        if (! $this->enabled() || ! $access->staff($user)) {
            return [];
        }$numbers = array_values(array_unique($numbers));
        $calls = [];
        foreach ($numbers as $id => $number) {
            $calls[] = new CallRecord(['id' => $id, 'direction' => 'incoming', 'caller_number' => $number]);
        }$matches = $this->matches($calls);
        $allowed = $access->customers($user)->whereIn('id', array_map(fn ($c) => $c->id, $matches))->pluck('id')->all();
        $out = [];
        foreach ($matches as $id => $customer) {
            if (in_array($customer->id, $allowed, true)) {
                $out[$numbers[$id]] = $customer;
            }
        }

        return $out;
    }

    public function lookup(User $user, string $number): ?Customer
    {
        return $this->lookupMany($user, [$number])[$number] ?? null;
    }

    public function linkTask(User $user, CallRecord $call, Task $task, ?int $expectedTaskId = null): void
    {
        abort_unless($this->enabled() && app(TelephonyAccessService::class)->mayRead($call, $user) && Gate::forUser($user)->allows('view', $task) && Gate::forUser($user)->allows('update', $task), 403);
        DB::transaction(function () use ($user, $call, $task, $expectedTaskId) {
            CallRecord::whereKey($call->id)->lockForUpdate()->firstOrFail();
            $existing = CrmCallLink::where('call_id', $call->id)->first();
            abort_unless(($existing?->task_id ?? null) === $expectedTaskId, 409);
            if ($existing?->task_id) {
                $previous = Task::find($existing->task_id);
                abort_unless($previous && Gate::forUser($user)->allows('update', $previous), 403);
            }
            $match = $this->projection($user, [$call])[$call->id] ?? null;
            CrmCallLink::updateOrCreate(['call_id' => $call->id], ['customer_id' => CrmCallLink::where('call_id', $call->id)->value('customer_id') ?? $match['id'] ?? null, 'task_id' => $task->id, 'linked_by' => $user->id, 'match_status' => $match ? 'unique' : 'unmatched']);
            app(AuditService::class)->record('intelligence.call.task_linked', $call, null, ['task_id' => $task->id]);
        });
    }
}
