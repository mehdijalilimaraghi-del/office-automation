<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Notifications;

use App\Modules\Notifications\Services\TelegramApi;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

final class TelegramWorkerLogTest extends TestCase
{
    public function test_failure_is_recorded_at_error_level_with_only_safe_fields(): void
    {
        Cache::shouldReceive('add')->once()->andReturn(true);
        Log::shouldReceive('error')->once()->with('Telegram worker failed', \Mockery::on(
            static fn (array $context): bool => array_keys($context) === [
                'stage', 'failure', 'exit_code', 'web_sapi', 'temp_writable',
            ] && $context['stage'] === 'process_run'
                && $context['failure'] === 'telegram_worker_temp_unavailable'
                && $context['exit_code'] === null
                && is_bool($context['temp_writable'])
        ));
        $method = new \ReflectionMethod(TelegramApi::class, 'recordWorkerFailure');
        $method->invoke(null, 'process_run', 'telegram_worker_temp_unavailable', null);
    }
}
