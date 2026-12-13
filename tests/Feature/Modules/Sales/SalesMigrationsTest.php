<?php

namespace Tests\Feature\Modules\Sales;

use App\Models\User;
use App\Modules\Sales\Models\CatalogItem;
use App\Modules\Sales\Models\TaxProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SalesMigrationsTest extends TestCase
{
    use RefreshDatabase;

    private function migration(string $name)
    {
        return require database_path('migrations/'.$name.'.php');
    }

    public function test_empty_sales_schema_rolls_back_and_rebuilds_without_touching_core_records(): void
    {
        $user = User::factory()->create(['name' => 'Core record preserved']);
        $files = ['2026_12_11_090000_create_sales_workspace', '2026_12_11_100000_create_sales_tax_profiles', '2026_12_11_110000_create_sales_tax_outbox', '2026_12_12_090000_add_referenced_sales_invoices', '2026_12_13_190000_create_intelligence_automation','2026_12_13_210000_add_production_query_indexes'];
        foreach (array_reverse($files) as $file) {
            $this->migration($file)->down();
        }
        $this->assertFalse(Schema::hasTable('sales_documents'));
        $this->assertFalse(Schema::hasTable('sales_tax_dispatches'));
        foreach ($files as $file) {
            $this->migration($file)->up();
        }
        $this->assertTrue(Schema::hasColumn('sales_documents', 'tax_configuration'));
        $this->assertTrue(Schema::hasColumn('sales_catalog_items', 'tax_unit_code'));
        $this->assertSame('uploaded_key', TaxProfile::findOrFail(1)->signer_mode);
        $this->assertSame('Core record preserved', $user->fresh()->name);
    }

    public function test_fiscal_numbering_prevents_destructive_rollback(): void
    {
        DB::table('sales_tax_sequences')->insert(['memory_id' => 'ABC123', 'next_serial' => 50, 'created_at' => now(), 'updated_at' => now()]);
        try {
            $this->migration('2026_12_11_110000_create_sales_tax_outbox')->down();
            $this->fail('Fiscal counter must survive');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('Refusing to remove fiscal', $e->getMessage());
        }
        $this->assertTrue(Schema::hasTable('sales_tax_dispatches'));
        $this->assertSame(50, (int) DB::table('sales_tax_sequences')->value('next_serial'));
    }

    public function test_commercial_records_prevent_destructive_rollback(): void
    {
        $item = CatalogItem::create(['code' => 'PRESERVE', 'name' => 'Preserved item', 'kind' => 'goods', 'unit' => 'piece', 'price_rial' => 100, 'is_active' => true]);
        try {
            $this->migration('2026_12_11_090000_create_sales_workspace')->down();
            $this->fail('Commercial records must survive');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('Commercial records exist', $e->getMessage());
        }
        $this->assertSame('Preserved item', $item->fresh()->name);
    }

    public function test_configured_tax_identity_prevents_destructive_rollback(): void
    {
        TaxProfile::find(1)->update(['memory_id' => 'ABC123']);
        try {
            $this->migration('2026_12_11_100000_create_sales_tax_profiles')->down();
            $this->fail('Configured identity must survive');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('Refusing to remove configured tax credentials', $e->getMessage());
        }
        $this->assertSame('ABC123', TaxProfile::find(1)->memory_id);
    }
}
