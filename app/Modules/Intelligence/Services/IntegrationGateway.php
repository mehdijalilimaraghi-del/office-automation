<?php

namespace App\Modules\Intelligence\Services;

use App\Models\User;
use App\Modules\Intelligence\Models\IntegrationJob;
use App\Modules\Intelligence\Models\IntegrationProvider;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class IntegrationGateway
{
    public function assertAvailable(User $user, int $id): IntegrationProvider
    {
        abort_unless($user->isActive() && $user->hasPermission('settings.manage'), 403);
        $provider = IntegrationProvider::findOrFail($id);
        abort_unless($provider->owner_id === $user->id && $provider->is_active && in_array($provider->driver, ['webhook', 'sms', 'storage', 'email'], true), 403);
        if ($provider->driver === 'email') {
            app(IntegrationEmail::class)->account($user, $provider);

            return $provider;
        }
        if ($provider->driver === 'storage') {
            app(IntegrationStorage::class)->validate($provider->configuration['disk'] ?? '');

            return $provider;
        }
        app(EndpointPolicy::class)->inspect($provider->configuration['endpoint'] ?? '', $provider->configuration['allowed_hosts'] ?? [], (bool) ($provider->configuration['allow_lan'] ?? false));

        return $provider;
    }

    public function queue(User $user, int $id, string $key, array $payload): IntegrationJob
    {
        if (strlen($key) > 64 || strlen(json_encode($payload, JSON_THROW_ON_ERROR)) > 65536) {
            throw new \InvalidArgumentException('Invalid integration payload.');
        }

        return DB::transaction(function () use ($user, $id, $key, $payload) {
            IntegrationProvider::whereKey($id)->lockForUpdate()->firstOrFail();
            $provider = $this->assertAvailable($user, $id);
            $fingerprint = hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR));
            $existing = IntegrationJob::where('provider_id', $id)->where('idempotency_key', $key)->first();
            if ($existing) {
                abort_unless(hash_equals($existing->fingerprint, $fingerprint) && $existing->owner_id === $user->id, 409);

                return $existing;
            }

            return IntegrationJob::create(['public_id' => (string) Str::uuid(), 'provider_id' => $id, 'owner_id' => $user->id, 'provider_revision' => $provider->revision, 'idempotency_key' => $key, 'fingerprint' => $fingerprint, 'payload' => $payload, 'next_at' => now('UTC')]);
        });
    }
}
