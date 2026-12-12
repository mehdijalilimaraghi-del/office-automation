<?php

namespace App\Modules\Sales\Providers;

use App\Modules\Sales\Console\PollTaxDispatches;
use App\Modules\Sales\Services\SalesAccess;
use App\Modules\Sales\Tax\TaxApiClient;
use App\Modules\Sales\Tax\TaxGateway;
use Illuminate\Support\ServiceProvider;

class SalesServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(SalesAccess::class);
        $this->app->bind(TaxGateway::class, TaxApiClient::class);
    }

    public function boot(): void
    {
        $this->commands([PollTaxDispatches::class]);
        $this->loadRoutesFrom(__DIR__.'/../routes.php');
    }
}
