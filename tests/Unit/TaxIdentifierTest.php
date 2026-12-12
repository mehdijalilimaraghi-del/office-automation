<?php

namespace Tests\Unit;

use App\Modules\Sales\Tax\TaxIdentifier;
use PHPUnit\Framework\TestCase;

final class TaxIdentifierTest extends TestCase
{
    public function test_identifiers_match_unchanged_official_sdk_reference_vectors(): void
    {
        $vectors = json_decode(file_get_contents(__DIR__.'/../Fixtures/tax-id-official-sdk-2.0.32.json'), true, 512, JSON_THROW_ON_ERROR);
        foreach ($vectors as $v) {
            $this->assertSame($v['tax_id'], (new TaxIdentifier)->generate($v['memory'], $v['serial'], new \DateTimeImmutable($v['at'])));
        }
    }

    public function test_out_of_range_serial_is_rejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        (new TaxIdentifier)->generate('ABC123', 1099511627776, new \DateTimeImmutable('2026-12-11T00:00:00Z'));
    }

    public function test_invalid_memory_is_rejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        (new TaxIdentifier)->generate('../ABC', 1, new \DateTimeImmutable('2026-12-11T00:00:00Z'));
    }
}
