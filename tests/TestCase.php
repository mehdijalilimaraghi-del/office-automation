<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Tests\Support\SqlServerTestDatabase;

abstract class TestCase extends BaseTestCase
{
    public function createApplication()
    {
        $app = parent::createApplication();
        SqlServerTestDatabase::assertSafe($app['config']->get('database'), $app['config']->get('app.env'));

        return $app;
    }
}
