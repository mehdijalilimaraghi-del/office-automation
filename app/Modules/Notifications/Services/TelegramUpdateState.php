<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Services;

final class TelegramUpdateState
{
    public static function validate(mixed $state): ?array
    {
        if (! is_array($state)) { return null; }
        foreach (['pts', 'date', 'qts'] as $key) {
            if (! isset($state[$key]) || ! is_int($state[$key]) || $state[$key] < 0) { return null; }
        }
        return array_intersect_key($state, array_flip(['pts', 'date', 'qts']));
    }
}
