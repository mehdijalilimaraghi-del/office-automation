<?php

declare(strict_types=1);

namespace App\Modules\Telephony\Providers;

use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use App\Modules\Telephony\Services\TelephonyAccessService;

class TelephonyServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Gate::define('telephony.manage', fn (User $user): bool => $user->isActive() && $user->hasPermission('settings.manage'));
        Gate::define('telephony.access', fn (User $user): bool => app(TelephonyAccessService::class)->canEnter($user));
        Gate::define('telephony.fax', fn (User $user): bool => app(\App\Modules\Telephony\Services\FaxAccessService::class)->mayRead($user));
        $this->loadRoutesFrom(__DIR__.'/../routes.php');
    }
}
