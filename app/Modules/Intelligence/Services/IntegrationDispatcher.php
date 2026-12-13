<?php

namespace App\Modules\Intelligence\Services;

use App\Models\User;
use App\Modules\Intelligence\Models\IntegrationJob;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class IntegrationDispatcher
{
    public function dispatch(): int
    {
        if (! Schema::hasTable('integration_jobs')) {
            return 0;
        }
        // An expired lease may have delivered remotely. Never replay an uncertain request.
        IntegrationJob::where('status', 'delivering')->where('lease_until', '<', now('UTC'))->update(['status' => 'unknown', 'error_code' => 'delivery_unconfirmed', 'finished_at' => now('UTC'), 'lease_token' => null]);
        $done = 0;
        foreach (IntegrationJob::whereIn('status', ['queued', 'retry'])->where('next_at', '<=', now('UTC'))->orderBy('id')->limit(25)->get() as $candidate) {
            $job = DB::transaction(function () use ($candidate) {
                $row = IntegrationJob::whereKey($candidate->id)->lockForUpdate()->first();
                if (! $row || ! in_array($row->status, ['queued', 'retry'], true) || $row->next_at->isFuture()) {
                    return null;
                }$row->update(['status' => 'delivering', 'lease_token' => (string) Str::uuid(), 'lease_until' => now('UTC')->addMinutes(2), 'attempts' => $row->attempts + 1]);

                return $row;
            });
            if (! $job) {
                continue;
            }
            $provider = null;
            try {
                $owner = User::findOrFail($job->owner_id);
                $provider = app(IntegrationGateway::class)->assertAvailable($owner, $job->provider_id);
                if ($provider->revision !== $job->provider_revision) {
                    throw new \DomainException('provider_changed');
                }
                $payload = $job->payload;
                if (isset($payload['source_type'],$payload['source_id']) && ! app(SourceCatalog::class)->view($owner, $payload['source_type'], (int) $payload['source_id'])) {
                    throw new \DomainException('source_access_changed');
                }
                if ($provider->driver === 'email') {
                    $result = app(IntegrationEmail::class)->deliver($owner, $provider, $job);
                    IntegrationJob::whereKey($job->id)->where('status', 'delivering')->where('lease_token', $job->lease_token)->update(['status' => $result, 'error_code' => $result === 'confirmed' ? null : 'smtp_unconfirmed', 'finished_at' => now('UTC'), 'lease_token' => null, 'lease_until' => null]);
                    $done += (int) ($result === 'confirmed');

                    continue;
                }
                if ($provider->driver === 'storage') {
                    app(IntegrationStorage::class)->deliver($provider, $job);
                    IntegrationJob::whereKey($job->id)->where('status', 'delivering')->where('lease_token', $job->lease_token)->update(['status' => 'confirmed', 'error_code' => null, 'finished_at' => now('UTC'), 'lease_token' => null, 'lease_until' => null]);
                    $done++;

                    continue;
                }
                $config = $provider->configuration;
                $client = app(EndpointPolicy::class)->client($config['endpoint'], $config['allowed_hosts'], (bool) ($config['allow_lan'] ?? false))->acceptJson()->withHeaders(['Idempotency-Key' => $job->public_id]);
                if ($token = $provider->secrets['bearer_token'] ?? null) {
                    $client = $client->withToken($token);
                }
                if ($provider->driver === 'sms') {
                    $payload = [$config['recipient_field'] => $config['recipient'], $config['message_field'] => $config['message']];
                }
                $response = $client->post($config['endpoint'], $payload);
                if ($response->successful()) {
                    $status = 'confirmed';
                    $error = null;
                    $done++;
                } elseif ($response->status() >= 400 && $response->status() < 500 && $response->status() !== 429) {
                    $status = 'failed';
                    $error = 'remote_rejected';
                } else {
                    $status = $provider->supports_idempotency && $job->attempts < 5 ? 'retry' : 'unknown';
                    $error = 'delivery_unconfirmed';
                }
            } catch (HttpException|ValidationException|\DomainException|ModelNotFoundException $e) {
                $status = 'cancelled';
                $error = 'authorization_or_configuration_changed';
            } catch (\Throwable $e) {
                $status = $provider?->supports_idempotency && $job->attempts < 5 ? 'retry' : 'unknown';
                $error = 'delivery_unconfirmed';
                Log::warning('Integration delivery deferred', ['job_id' => $job->id, 'exception_class' => $e::class]);
            }
            IntegrationJob::whereKey($job->id)->where('status', 'delivering')->where('lease_token', $job->lease_token)->update(['status' => $status, 'error_code' => $error, 'next_at' => now('UTC')->addSeconds(min(3600, 60 * (2 ** $job->attempts))), 'finished_at' => $status === 'retry' ? null : now('UTC'), 'lease_token' => null, 'lease_until' => null]);
        }

        return $done;
    }
}
