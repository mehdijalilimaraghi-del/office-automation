<?php

declare(strict_types=1);

namespace App\Modules\Email\Http\Middleware;

use App\Modules\Email\Services\EmailAccess;
use Closure;
use Illuminate\Http\Request;

final class EnsureEmailSchema
{
    public function handle(Request $request, Closure $next)
    {
        abort_unless(app(EmailAccess::class)->ready(), 503, 'جدول‌های ماژول ایمیل هنوز نصب نشده‌اند؛ Migration تأییدشدهٔ این نسخه باید اجرا شود.');

        return $next($request);
    }
}
