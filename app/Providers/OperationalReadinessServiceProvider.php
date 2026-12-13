<?php

namespace App\Providers;

use App\Support\Operations\RuntimeHealth;
use Illuminate\Console\Events\ScheduledTaskFailed;
use Illuminate\Console\Events\ScheduledTaskStarting;
use Illuminate\Queue\Events\JobExceptionOccurred;
use Illuminate\Queue\Events\Looping;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

final class OperationalReadinessServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(RuntimeHealth::class);
    }

    public function boot(): void
    {
        Event::listen(ScheduledTaskStarting::class, fn () => app(RuntimeHealth::class)->beat('scheduler'));
        Event::listen(ScheduledTaskFailed::class, fn ($event) => app(RuntimeHealth::class)->failure('scheduler', $event->exception));
        Event::listen(Looping::class, fn () => app(RuntimeHealth::class)->beat('worker'));
        Event::listen(JobExceptionOccurred::class, fn ($event) => app(RuntimeHealth::class)->failure('worker', $event->exception));
    }
}
