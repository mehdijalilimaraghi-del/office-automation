<?php

namespace App\Modules\Intelligence\Services;

use App\Core\ExternalParties\Services\PhoneIdentityService;
use App\Models\User;
use App\Modules\Sales\Services\SalesAccess;
use App\Modules\Telephony\Models\Device;
use App\Modules\Telephony\Models\Extension;
use App\Modules\Telephony\Services\TelephonyAccessService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Validation\ValidationException;

final class LiveCrmCalls
{
    private function key(Device $device): string
    {
        return 'intelligence.live-calls.'.$device->id.'.'.$device->token_hash;
    }

    public function report(Device $device, array $data): void
    {
        if (! app(CrmCalls::class)->enabled()) {
            Cache::forget($this->key($device));

            return;
        }
        if (! $device->applied_revision || ! hash_equals($device->applied_revision, $data['configuration_revision'])) {
            throw ValidationException::withMessages(['configuration_revision' => 'تنظیمات مرکز تلفن همگام نیست.']);
        }
        $valid = Extension::where('is_active', true)->pluck('number')->all();
        foreach ($data['calls'] as $call) {
            if (! in_array($call['extension'], $valid, true)) {
                throw ValidationException::withMessages(['calls' => 'داخلی مقصد معتبر نیست.']);
            }
        }
        Cache::put($this->key($device), Crypt::encryptString(json_encode(['revision' => $data['configuration_revision'], 'received_at' => now()->toIso8601String(), 'calls' => $data['calls']], JSON_THROW_ON_ERROR)), now()->addSeconds(25));
    }

    public function snapshot(User $user): array
    {
        if (! $user->isActive() || ! app(CrmCalls::class)->enabled() || ! app(SalesAccess::class)->staff($user)) {
            return [];
        }
        $access = app(TelephonyAccessService::class);
        $admin = $access->administers($user);
        $units = $access->departmentIds($user);
        $pending = [];
        $numbers = Extension::where('is_active', true)->when(! $admin, fn ($q) => $q->where(fn ($q) => $q->where(fn ($q) => $q->where('owner_type', 'user')->where('user_id', $user->id))->orWhere(fn ($q) => $q->where('owner_type', 'department')->whereIn('department_id', $units))))->pluck('number')->all();
        $out = [];
        foreach (Device::where('status', 'linked')->get() as $device) {
            $encrypted = Cache::get($this->key($device));
            if (! is_string($encrypted)) {
                continue;
            }
            try {
                $snapshot = json_decode(Crypt::decryptString($encrypted), true, 32, JSON_THROW_ON_ERROR);
            } catch (\Throwable) {
                continue;
            }
            if (($snapshot['revision'] ?? null) !== $device->applied_revision || CarbonImmutable::parse($snapshot['received_at'])->lt(now()->subSeconds(25))) {
                continue;
            }
            foreach ($snapshot['calls'] as $call) {
                if (! in_array($call['extension'], $numbers, true)) {
                    continue;
                }$pending[] = ['device_id' => $device->id, ...$call];
            }
        }$matches = app(CrmCalls::class)->lookupMany($user, array_column($pending, 'number'));
        foreach ($pending as $call) {
            $customer = $matches[$call['number']] ?? null;
            if (! $customer) {
                continue;
            }$out[] = ['id' => hash('sha256', $call['device_id'].':'.$call['id']), 'extension' => $call['extension'], 'state' => $call['state'], 'number' => app(PhoneIdentityService::class)->displayNumber($call['number']), 'customer' => ['id' => $customer->id, 'name' => $customer->name, 'url' => route('sales.customers.show', $customer->id, false)]];
        }

        return array_slice($out, 0, 20);
    }
}
