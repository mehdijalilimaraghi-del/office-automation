<?php

namespace Tests\Support;

final class SqlServerTestDatabase
{
    public static function assertSafe(array $config, string $environment): void
    {
        $connection = $config['connections']['sqlsrv'] ?? [];
        if ($environment !== 'testing' || ($config['default'] ?? null) !== 'sqlsrv' || ($connection['database'] ?? null) !== 'office_automation_test' || ! in_array(strtolower((string) ($connection['host'] ?? '')), ['localhost', '127.0.0.1', '::1'], true) || ! empty($connection['url'])) {
            throw new \RuntimeException('Tests refused: only local SQL Server office_automation_test without a connection URL is allowed. No migration may run on another database.');
        }
    }
}
