<?php

use App\Http\Middleware\EnsureUserHasPermission;
use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(
    basePath: dirname(__DIR__)
)
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (
        Middleware $middleware
    ): void {
        $middleware->trimStrings(except: ['tax_key_password','imap_password','smtp_password','bearer_token','client_secret']);

        $middleware->web(append: [
            \App\Http\Middleware\EnsureActiveUser::class,
            \App\Http\Middleware\ResponseSecurityHeaders::class,
            HandleInertiaRequests::class,
        ]);

        $middleware->validateCsrfTokens(except: [
            'correspondence/scanner/upload/*',
        ]);

        $middleware->alias([
            'permission' => EnsureUserHasPermission::class,
        ]);
    })
    ->withExceptions(function (
        Exceptions $exceptions
    ): void {
        $exceptions->dontFlash(['imap_password', 'smtp_password', 'tax_key_password','bearer_token','client_secret', 'bot_token', 'api_hash', 'proxy_secret']);
    })
    ->create();
