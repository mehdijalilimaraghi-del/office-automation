<?php

namespace App\Support\Operations;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

final class RuntimeHealth
{
    private array $last = [];

    public function beat(string $type): void
    {
        if (! in_array($type, ['scheduler', 'worker'], true)) {
            return;
        }if (($this->last[$type] ?? 0) > time() - 20) {
            return;
        }$this->last[$type] = time();
        try {
            Cache::put('office.runtime.'.$type, now('UTC')->toIso8601String(), now()->addDays(7));
        } catch (\Throwable $e) {
            Log::warning('Runtime heartbeat unavailable', ['exception_class' => $e::class]);
        }
    }

    public function failure(string $type, \Throwable $error): void
    {
        try {
            Cache::put('office.runtime.failure.'.$type, ['at' => now('UTC')->toIso8601String(), 'exception_class' => $error::class], now()->addDays(7));
        } catch (\Throwable $e) {
            Log::warning('Runtime failure telemetry unavailable', ['exception_class' => $e::class]);
        }
    }

    public function snapshot(): array
    {
        $out = [];
        foreach (['scheduler', 'worker'] as $type) {
            $time = Cache::get('office.runtime.'.$type);
            $out[$type] = ['last_seen_at' => $time, 'age_seconds' => $time ? max(0, now('UTC')->diffInSeconds(CarbonImmutable::parse($time), true)) : null, 'last_failure' => Cache::get('office.runtime.failure.'.$type)];
        }

        return $out;
    }
}
