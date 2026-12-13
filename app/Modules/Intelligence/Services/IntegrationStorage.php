<?php

namespace App\Modules\Intelligence\Services;

use App\Modules\Intelligence\Models\IntegrationJob;
use App\Modules\Intelligence\Models\IntegrationProvider;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

final class IntegrationStorage
{
    public function disks(): array
    {
        return array_keys(array_filter(config('filesystems.disks', []), fn ($disk, $name) => $name !== 'public' && ($disk['visibility'] ?? 'private') === 'private' && ($disk['driver'] ?? null) === 'local', ARRAY_FILTER_USE_BOTH));
    }

    public function validate(string $name): void
    {
        if (! in_array($name, $this->disks(), true)) {
            throw ValidationException::withMessages(['disk' => 'فضای ذخیره‌سازی خصوصی و از پیش پیکربندی‌شده انتخاب کنید.']);
        }
    }

    public function deliver(IntegrationProvider $provider, IntegrationJob $job): void
    {
        $name = $provider->configuration['disk'] ?? '';
        $this->validate($name);
        $disk = Storage::disk($name);
        $id = strtolower($job->public_id);
        $path = 'integration-events/'.$provider->id.'/'.$id.'.json';
        $content = json_encode(['schema_version' => 1, 'event_id' => $id, 'payload' => $job->payload], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        if ($disk->exists($path)) {
            if ($disk->size($path) > 131072 || ! hash_equals(hash('sha256', $content), hash('sha256', $disk->get($path)))) {
                throw new \DomainException('storage_content_conflict');
            }

            return;
        }
        if (! $disk->put($path, $content, ['visibility' => 'private'])) {
            throw new \RuntimeException('storage_write_failed');
        }
        if (! hash_equals(hash('sha256', $content), hash('sha256', $disk->get($path)))) {
            throw new \DomainException('storage_verification_failed');
        }
    }
}
