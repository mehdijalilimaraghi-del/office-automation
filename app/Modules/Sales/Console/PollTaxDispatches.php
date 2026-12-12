<?php

namespace App\Modules\Sales\Console;

use App\Modules\Sales\Tax\TaxOutbox;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;

final class PollTaxDispatches extends Command
{
    protected $signature = 'sales:tax-inquire {--limit=10}';

    protected $description = 'Inquire existing fiscal submissions; never automatically send or replay an invoice';

    public function handle(TaxOutbox $outbox): int
    {
        if (! Schema::hasTable('sales_tax_dispatches')) {
            $this->line('Tax outbox is not installed; nothing queried.');

            return self::SUCCESS;
        }
        $this->info('Tax requests checked: '.$outbox->poll((int) $this->option('limit')));

        return self::SUCCESS;
    }
}
