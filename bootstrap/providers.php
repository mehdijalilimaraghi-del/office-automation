<?php

use App\Core\CoreServiceProvider;
use App\Modules\Email\Providers\EmailServiceProvider;
use App\Modules\Notifications\Providers\NotificationServiceProvider;
use App\Modules\Planning\Providers\PlanningServiceProvider;
use App\Modules\Sales\Providers\SalesServiceProvider;
use App\Providers\AppServiceProvider;

return [
    PlanningServiceProvider::class,
    AppServiceProvider::class,
    CoreServiceProvider::class,
    NotificationServiceProvider::class,
    EmailServiceProvider::class,
    SalesServiceProvider::class,
];
