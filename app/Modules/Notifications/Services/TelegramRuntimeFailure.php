<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Services;

final class TelegramRuntimeFailure
{
    public static function classify(\Throwable $error, string $stage): string
    {
        // Only fixed codes leave the worker. Exception messages can contain secrets.
        $networkFailure = false;
        for ($depth = 0; $error !== null && $depth < 6; $depth++, $error = $error->getPrevious()) {
            $message = strtoupper($error->getMessage());
            if (str_contains($message, 'HELP.GETCONFIG')
                && (str_contains($message, 'TIMEOUT') || str_contains($message, 'TIMED OUT'))) {
                return 'config_timeout';
            }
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
            if (str_contains($message, 'COULD NOT START IPC SERVER') || str_contains($message, 'COULD NOT CONNECT TO MADELINEPROTO')) {
                return 'ipc_unavailable';
            }
            if (str_contains($message, 'STARTABLE FIBERS') || str_contains($message, 'PSR EXTENSION')
                || str_contains($message, 'UNDEFINED METHOD') || str_contains($message, 'NOT FOUND') && str_contains($message, 'CLASS')) {
                return 'runtime_incompatible';
            }
            if (str_contains($message, 'PERMISSION DENIED') || str_contains($message, 'ACCESS IS DENIED')
                || str_contains($message, 'READ-ONLY FILE SYSTEM')) {
                return 'session_unavailable';
            }
            if (str_contains($message, 'TIMED OUT') || str_contains($message, 'TIMEOUT')
                || str_contains($message, 'CONNECTION REFUSED') || str_contains($message, 'CONNECTION RESET')
                || str_contains($message, 'NAME RESOLUTION') || str_contains($message, 'CONNECT FAILED')) {
                $networkFailure = true;
            }
        }

        return $networkFailure ? 'network_failed' : (in_array($stage, ['settings', 'initialization'], true) ? 'initialization_failed' : 'login_failed');
    }

    /** A support reference containing no exception messages, paths or credentials. */
    public static function reference(\Throwable $error, string $stage): string
    {
        $stage = match ($stage) {
            'settings' => 'SET', 'initialization' => 'INIT', 'login' => 'LOGIN', 'request' => 'REQ', default => 'UNKNOWN',
        };
        $origin = 'PHP'.match (true) {
            $error instanceof \TypeError => 'TypeError',
            $error instanceof \Error => 'Error',
            $error instanceof \RuntimeException => 'RuntimeException',
            default => 'Exception',
        };
        $line = 0;
        for ($depth = 0; $error !== null && $depth < 6; $depth++, $error = $error->getPrevious()) {
            $path = str_replace('\\', '/', $error->getFile());
            $file = basename($path);
            if ($path === 'MadelineProto') {
                $origin = 'MP-Internal';
                $line = $error->getLine();
                continue;
            }
            if (preg_match('~/(vendor/(?:danog/madelineproto|amphp/[^/]+|revolt/event-loop))/~i', $path, $match)
                && preg_match('/\A[A-Za-z][A-Za-z0-9_]*\.php\z/', $file)) {
                $package = str_starts_with(strtolower($match[1]), 'vendor/danog/') ? 'MP' : 'ASYNC';
                $origin = $package.'-'.substr($file, 0, -4);
                $line = $error->getLine();
            }
        }
        return 'TG3-'.$stage.'-'.$origin.'-'.$line;
    }

    public static function safeReference(mixed $reference): ?string
    {
        return is_string($reference) && preg_match('/\ATG[23]-(?:SET|INIT|LOGIN|REQ|UNKNOWN)-(?:PHP(?:TypeError|Error|RuntimeException|Exception)?|(?:MP|ASYNC)-[A-Za-z][A-Za-z0-9_]*)-[0-9]{1,6}\z/', $reference)
            ? $reference : null;
    }
}
