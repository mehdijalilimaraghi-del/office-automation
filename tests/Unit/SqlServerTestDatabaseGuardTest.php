<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Tests\Support\SqlServerTestDatabase;

class SqlServerTestDatabaseGuardTest extends TestCase
{
    private function config(): array
    {
        return ['default' => 'sqlsrv', 'connections' => ['sqlsrv' => ['database' => 'office_automation_test', 'host' => 'localhost', 'url' => null]]];
    }

    public function test_local_dedicated_test_database_is_allowed(): void
    {
        SqlServerTestDatabase::assertSafe($this->config(), 'testing');
        $this->addToAssertionCount(1);
    }

    public function test_business_database_remote_host_url_and_non_test_environment_are_refused(): void
    {
        $cases = [];
        $c = $this->config();
        $c['connections']['sqlsrv']['database'] = 'office_automation';
        $cases[] = [$c, 'testing'];
        $c = $this->config();
        $c['connections']['sqlsrv']['host'] = 'production.example';
        $cases[] = [$c, 'testing'];
        $c = $this->config();
        $c['connections']['sqlsrv']['url'] = 'sqlsrv://example';
        $cases[] = [$c, 'testing'];
        $c = $this->config();
        $c['default'] = 'sqlite';
        $cases[] = [$c, 'testing'];
        $cases[] = [$this->config(), 'production'];
        foreach ($cases as [$config,$environment]) {
            $caught = false;
            try {
                SqlServerTestDatabase::assertSafe($config, $environment);
            } catch (\RuntimeException) {
                $caught = true;
            }$this->assertTrue($caught);
        }
    }
}
