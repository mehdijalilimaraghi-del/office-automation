<?php

declare(strict_types=1);

namespace App\Modules\Telephony\Services;

use App\Modules\Telephony\Models\Device;
use App\Modules\Telephony\Models\Fax;
use App\Modules\Telephony\Models\FaxJob;
use Illuminate\Support\Facades\DB;

/** Each job authorizes exactly one physical attempt. Unknown outcomes are never automatically redialled. */
final class FaxDispatchService
{
    public function claim(Device $device, string $claimKey, bool $supportsDestinationExtension = false): ?FaxJob
    {
        return DB::transaction(function () use ($device, $claimKey, $supportsDestinationExtension): ?FaxJob {
            Device::query()->whereKey($device->id)->lockForUpdate()->firstOrFail();
            // Expiration is reconciliation only; it never grants another physical attempt.
            FaxJob::query()->where('device_id', $device->id)->where('status', 'sending')
                ->where('started_at', '<', now()->subSeconds((int) app(FaxConfigurationService::class)->settings()['max_seconds'] + 600))
                ->update(['status' => 'needs_review', 'updated_at' => now()]);
            $existing = FaxJob::query()->where('device_id', $device->id)->where('claim_key', $claimKey)->lockForUpdate()->first();
            if ($existing) {
                return filled($existing->destination_extension) && ! $supportsDestinationExtension ? null : $existing;
            }
            if (FaxJob::query()->where('device_id', $device->id)->whereIn('status', ['preparing', 'sending', 'needs_review'])->exists()) {
                return null;
            }
            $job = FaxJob::query()->where('device_id', $device->id)->where('status', 'queued')->when(! $supportsDestinationExtension, fn ($query) => $query->whereNull('destination_extension'))->orderBy('id')->lockForUpdate()->first();
            if (! $job) {
                return null;
            }
            $job->update(['status' => 'preparing', 'claim_key' => $claimKey, 'claimed_at' => now()]);

            return $job;
        });
    }

    public function start(Device $device, FaxJob $job, string $claimKey, string $attemptId, string $preparedHash): FaxJob
    {
        return DB::transaction(function () use ($device, $job, $claimKey, $attemptId, $preparedHash): FaxJob {
            $locked = $this->owned($device, $job, $claimKey);
            if ($locked->attempt_id !== null) {
                abort_unless(strtolower($locked->attempt_id) === strtolower($attemptId) && $locked->prepared_sha256 === $preparedHash, 409);
                return $locked;
            }
            abort_unless($locked->status === 'preparing', 409);
            $locked->update(['status' => 'sending', 'attempt_id' => $attemptId, 'prepared_sha256' => $preparedHash, 'started_at' => now()]);

            return $locked;
        });
    }

    public function complete(Device $device, FaxJob $job, string $claimKey, string $attemptId, Fax $fax): FaxJob
    {
        return DB::transaction(function () use ($device, $job, $claimKey, $attemptId, $fax): FaxJob {
            $locked = $this->owned($device, $job, $claimKey);
            abort_unless(strtolower((string) $locked->attempt_id) === strtolower($attemptId) && (int) $fax->device_id === (int) $device->id
                && $fax->direction === 'outgoing' && $fax->destination_number === $locked->destination_number
                && $fax->original_sha256 === $locked->prepared_sha256 && $fax->occurred_at->gte($locked->started_at), 409);
            if ($locked->fax_id !== null) {
                abort_unless((int) $locked->fax_id === (int) $fax->id, 409);
                return $locked;
            }
            abort_unless(in_array($locked->status, ['sending', 'needs_review', 'reviewed'], true), 409);
            $locked->update(['status' => $fax->success ? 'succeeded' : 'failed', 'fax_id' => $fax->id, 'completed_at' => now()]);

            return $locked;
        });
    }

    private function owned(Device $device, FaxJob $job, string $claimKey): FaxJob
    {
        $locked = FaxJob::query()->whereKey($job->id)->lockForUpdate()->firstOrFail();
        abort_unless((int) $locked->device_id === (int) $device->id && hash_equals(strtolower((string) $locked->claim_key), strtolower($claimKey)), 404);

        return $locked;
    }
}
