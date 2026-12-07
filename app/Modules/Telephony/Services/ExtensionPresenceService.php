<?php

declare(strict_types=1);

namespace App\Modules\Telephony\Services;

use App\Modules\Telephony\Models\Device;
use App\Modules\Telephony\Models\Extension;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;

/** Ephemeral availability only. No caller identities, destinations or channel IDs. */
final class ExtensionPresenceService
{
    private function key(Device $device): string
    {
        return 'telephony.presence.'.$device->id.'.'.$device->token_hash;
    }

    public function report(Device $device, array $data): void
    {
        if (! $device->applied_revision || ! hash_equals($device->applied_revision, $data['configuration_revision'])) {
            throw ValidationException::withMessages(['configuration_revision' => 'تنظیمات مرکز تلفن هنوز همگام نیست.']);
        }
        $numbers = Extension::query()->where('is_active', true)->pluck('number')->all();
        if (array_diff(array_column($data['extensions'], 'number'), $numbers)) {
            throw ValidationException::withMessages(['extensions' => 'داخلی گزارش‌شده در تنظیمات فعال وجود ندارد.']);
        }
        Cache::put($this->key($device), [
            'revision' => $data['configuration_revision'], 'observed_at' => now()->toIso8601String(),
            'extensions' => $data['extensions'],
        ], now()->addDay());
    }

    public function snapshot(): array
    {
        $rows = Extension::query()->where('is_active', true)->orderBy('number')->get(['number', 'ring_strategy', 'ring_members']);
        $reports = [];
        foreach (Device::query()->where('status', 'linked')->get() as $device) {
            $report = Cache::get($this->key($device));
            if ($report && $report['revision'] === $device->applied_revision) {
                foreach ($report['extensions'] as $entry) {
                    $reports[$entry['number']][] = ['state' => \Carbon\CarbonImmutable::parse($report['observed_at'])->gt(now()->subSeconds(25)) ? $entry['state'] : 'unknown', 'observed_at' => $report['observed_at']];
                }
            }
        }
        $states = [];
        foreach ($rows as $extension) {
            $entries = $reports[$extension->number] ?? [];
            // Multiple linked engines reporting conflicting states must not imply availability.
            $states[$extension->number] = count(array_unique(array_column($entries, 'state'))) === 1
                ? collect($entries)->sortByDesc('observed_at')->first()
                : ['state' => 'unknown', 'observed_at' => null];
        }

        return ['extensions' => $states, 'sampled_at' => now()->toIso8601String()];
    }
}
