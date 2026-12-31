<?php

declare(strict_types=1);

namespace App\Shared\Support;

use Closure;

/** Memoize read-only page checks for the lifetime of one HTTP request. */
final class RequestMemo
{
    public static function remember(string $key, Closure $resolve): mixed
    {
        if (! app()->bound('request') || (app()->runningInConsole() && ! app()->runningUnitTests())) {
            return $resolve();
        }

        $request = request();
        if (! $request->isMethodSafe() || ! $request->route()) {
            return $resolve();
        }

        $values = $request->attributes->get(self::class, []);
        if (! array_key_exists($key, $values)) {
            $value = $resolve();
            $values = $request->attributes->get(self::class, []);
            $values[$key] = $value;
            $request->attributes->set(self::class, $values);
        }

        return $values[$key];
    }
}
