<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

final class TelegramRuntimeLoggerTest extends TestCase
{
    public function test_sdk_logger_can_start_without_a_log_file(): void
    {
        // The SDK installs process-wide error handlers, so isolate its initialization.
        $code = <<<'PHP'
require 'vendor/autoload.php';
$settings = new \danog\MadelineProto\Settings\Logger;
\App\Modules\Notifications\Services\TelegramRuntimeLogger::configure($settings);
if ($settings->getType() !== \danog\MadelineProto\Logger::CALLABLE_LOGGER || !is_callable($settings->getExtra())) { exit(2); }
$logger = \danog\MadelineProto\Logger::constructorFromSettings($settings);
$logger->logger('Synthetic diagnostic');
echo 'initialized';
PHP;
        $process = new Process([PHP_BINARY, '-r', $code], dirname(__DIR__, 2), timeout: 20);
        $process->run();
        $this->assertTrue($process->isSuccessful(), $process->getErrorOutput());
        $this->assertSame('initialized', $process->getOutput());
    }
}
