<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Services;

final class TelegramRuntimeFailure
{
    public static function classify(\Throwable $error, string $stage): string
    {
        // Only fixed codes leave the worker. Exception messages can contain secrets.
        for ($depth = 0; $error !== null && $depth < 6; $depth++, $error = $error->getPrevious()) {
            $message = strtoupper($error->getMessage());
            if (str_contains($message, 'API_ID_INVALID') || str_contains($message, 'API_HASH_INVALID')) {
                return 'api_credentials_invalid';
            }
            if (str_contains($message, 'ACCESS_TOKEN_INVALID') || str_contains($message, 'BOT_TOKEN_INVALID')
                || str_contains($message, 'ACCESS_TOKEN_EXPIRED')) {
                return 'bot_token_invalid';
            }
            if (str_contains($message, 'FLOOD_WAIT')) {
                return 'rate_limited';
            }
            if (str_contains($message, 'PERMISSION DENIED') || str_contains($message, 'ACCESS IS DENIED')
                || str_contains($message, 'READ-ONLY FILE SYSTEM')) {
                return 'session_unavailable';
            }
            if (str_contains($message, 'TIMED OUT') || str_contains($message, 'TIMEOUT')
                || str_contains($message, 'CONNECTION REFUSED') || str_contains($message, 'CONNECTION RESET')
                || str_contains($message, 'NAME RESOLUTION') || str_contains($message, 'CONNECT FAILED')) {
                return 'network_failed';
            }
        }

        return $stage === 'initialization' ? 'initialization_failed' : 'login_failed';
    }
}
