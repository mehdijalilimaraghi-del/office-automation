<?php

namespace App\Modules\Sales\Http\Middleware;

use App\Modules\Sales\Services\SalesAccess;

class EnsureSalesAccess
{
    public function handle($request, \Closure $next)
    {
        $a = app(SalesAccess::class);
        abort_unless($a->ready(), 503, 'بخش فروش نیازمند به‌روزرسانی ساختار پایگاه داده است.');
        abort_unless($a->enter($request->user()), 403);

        return $next($request);
    }
}
