<?php

declare(strict_types=1);

namespace App\Modules\Email\Providers;

use App\Modules\Email\Console\CheckUnitEmail;
use App\Modules\Email\Contracts\EmailSender;
use App\Modules\Email\Contracts\MailboxGateway;
use App\Modules\Email\Http\Middleware\EnsureEmailSchema;
use App\Modules\Email\Services\ImapMailboxGateway;
use App\Modules\Email\Services\SmtpEmailSender;
use Illuminate\Support\ServiceProvider;

final class EmailServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(MailboxGateway::class, ImapMailboxGateway::class);
        $this->app->bind(EmailSender::class, SmtpEmailSender::class);
    }

    public function boot(): void
    {
        $this->commands([CheckUnitEmail::class]);
        $this->app['router']->aliasMiddleware('email.ready', EnsureEmailSchema::class);
        $this->loadRoutesFrom(__DIR__.'/../routes.php');
    }
}
