<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

final class EnsureActiveUser
{
    public function handle(Request $request, Closure $next)
    {
        if ($request->user() && ! $request->user()->isActive()) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            if($request->expectsJson()){return response()->json(['error'=>'session_inactive'],403);}abort(403,'حساب شما غیرفعال شده است؛ با مسئول سامانه تماس بگیرید.');
        }

return $next($request);
    }
}
