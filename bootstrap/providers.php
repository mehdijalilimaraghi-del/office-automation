<?php

use App\Core\CoreServiceProvider;
use App\Modules\Email\Providers\EmailServiceProvider;
use App\Modules\Notifications\Providers\NotificationServiceProvider;
use App\Providers\AppServiceProvider;

return [
    AppServiceProvider::class,
    CoreServiceProvider::class,
    NotificationServiceProvider::class,
    EmailServiceProvider::class,
    \App\Modules\Sales\Providers\SalesServiceProvider::class,
];
