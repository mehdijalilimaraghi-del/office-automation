<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Services;

use danog\MadelineProto\Logger;
use danog\MadelineProto\Settings\Logger as LoggerSettings;

final class TelegramRuntimeLogger
{
    public static function configure(LoggerSettings $settings): void
    {
        // FILE_LOGGER appends ".log" to NUL and /dev/null. Discard SDK output.
        $settings->setType(Logger::CALLABLE_LOGGER)->setExtra(static function (): void {});
    }
}
