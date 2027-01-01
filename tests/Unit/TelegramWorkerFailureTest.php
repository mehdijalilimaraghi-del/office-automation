<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Modules\Notifications\Services\TelegramRuntimeFailure;
use PHPUnit\Framework\TestCase;

final class TelegramWorkerFailureTest extends TestCase
{
    public function test_worker_output_is_reduced_to_fixed_codes(): void
    {
        foreach ([
            'A temporary file could not be opened to write the process output: private-path' => 'telegram_worker_temp_unavailable',
            'Access is denied private-token' => 'telegram_worker_permission',
            'Call to undefined function proc_open()' => 'telegram_worker_execution_disabled',
            'PHP Fatal error: private-token' => 'telegram_worker_bootstrap',
            'unexpected output private-token' => 'telegram_transport_unconfirmed',
        ] as $output => $expected) {
            $this->assertSame($expected, TelegramRuntimeFailure::workerFailure($output));
        }
    }
}
