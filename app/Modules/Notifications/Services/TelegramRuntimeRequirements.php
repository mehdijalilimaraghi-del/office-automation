<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Services;

final class TelegramRuntimeRequirements
{
    // Required by the installed MadelineProto package and its startup checks.
    public const EXTENSIONS = ['xml', 'dom', 'fileinfo', 'json', 'filter', 'hash', 'zlib'];

    public static function missingExtensions(): array
    {
        return array_values(array_filter(self::EXTENSIONS, static fn (string $name): bool => ! extension_loaded($name)));
    }
}
