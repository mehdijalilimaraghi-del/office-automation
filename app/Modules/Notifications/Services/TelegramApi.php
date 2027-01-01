<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Services;

use App\Modules\Notifications\Models\TelegramBot;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Process\Process;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use RuntimeException;

class TelegramApi
{
    private ?array $configuration = null;

    private function sessionKey(string $token, array $configuration): string
    {
        return hash_hmac('sha256', $token.json_encode($configuration), (string) config('app.key'));
    }

    /** Run the database removal while no worker can use this exact session. */
    public function removeSession(string $token, array $configuration, \Closure $removeConfiguration): bool
    {
        $key = $this->sessionKey($token, $configuration);
        return Cache::lock('telegram-session-'.$key, 120)->block(3, function () use ($key, $removeConfiguration): bool {
            $removeConfiguration();
            $session = storage_path('app/private/telegram/'.$key);
            if (is_link($session)) { return false; }
            try {
                if (is_dir($session)) { File::deleteDirectory($session); }
            } catch (\Throwable) {
                return false;
            }
            clearstatcache(true, $session);
            return ! is_dir($session);
        });
    }

    public function usingConfiguration(array $configuration): static
    {
        $copy = clone $this;
        $copy->configuration = $configuration;
        return $copy;
    }

    public static function usesProxy(array $configuration): bool
    {
        return array_key_exists('use_proxy', $configuration)
            ? (bool) $configuration['use_proxy'] : ! empty($configuration['proxy_host']);
    }

    public function request(string $token, string $method, array $parameters = []): array
    {
        $configuration = $this->configuration ?? TelegramBot::query()->find(1)?->transport_config ?? [];
        if (self::usesProxy($configuration) && ($configuration['proxy_type'] ?? 'mtproto') !== 'mtproto') {
            return ['ok' => false, 'result' => null, 'code' => 503, 'retry_after' => 0, 'failure' => 'proxy_removed'];
        }
        if (! self::usesProxy($configuration)) {
            if ($this->configuration === null) {
                $current = TelegramBot::query()->find(1);
                if (! $current?->enabled || ! hash_equals($current->token, $token)
                    || ($current->transport_config ?? []) !== $configuration) {
                    throw new RuntimeException('telegram_transport_unconfirmed');
                }
            }
            return app(TelegramBotHttpApi::class)->request($token, $method, $parameters);
        }
        if ($method === 'getWebhookInfo') {
            // Native MTProto receives updates independently of the HTTP Bot API webhook.
            return ['ok' => true, 'result' => ['url' => ''], 'code' => 200, 'retry_after' => 0];
        }
        if (! in_array($method, ['getMe', 'getUpdates', 'getPairingState', 'getPairingUpdates', 'sendMessage', 'sendDocument'], true)) {
            throw new RuntimeException('telegram_method_unsupported');
        }
        $key = $this->sessionKey($token, $configuration);
        $session = storage_path('app/private/telegram/'.$key);
        $stage = 'session_lock';
        $exitCode = null;
        try {
            return Cache::lock('telegram-session-'.$key, 120)->block(3, function () use ($token, $method, $parameters, $configuration, $session, &$stage, &$exitCode): array {
                $stage = 'session_prepare';
                if ($this->configuration === null) {
                    $current = TelegramBot::query()->find(1);
                    if (! $current || ! $current->enabled || ! hash_equals($current->token, $token)
                        || ($current->transport_config ?? []) !== $configuration) {
                        throw new RuntimeException('telegram_connection_changed');
                    }
                }
                if (! is_dir($session) && ! mkdir($session, 0700, true) && ! is_dir($session)) {
                    throw new RuntimeException('telegram_session_unavailable');
                }
                // PHP_BINDIR is a compile-time default and can differ from the running
                // installation (including Scoop and IIS FastCGI).
                $php = in_array(PHP_SAPI, ['cli', 'cli-server'], true)
                    ? PHP_BINARY
                    : dirname(PHP_BINARY).DIRECTORY_SEPARATOR.(PHP_OS_FAMILY === 'Windows' ? 'php.exe' : 'php');
                if (! is_file($php)) {
                    throw new RuntimeException('telegram_php_cli_unavailable');
                }
                $command = [$php];
                // IIS can load a different ini from a separately launched CLI process.
                // Use the web runtime's loaded ini when available.
                $ini = php_ini_loaded_file();
                if ($ini !== false) {
                    if (! is_file($ini) || ! is_readable($ini)) { throw new RuntimeException('telegram_php_ini_unavailable'); }
                    array_push($command, '-c', $ini);
                }
                $command[] = base_path('app/Modules/Notifications/Runtime/mtproto.php');
                // The worker has its own 45-second deadline. Allow it to finish on
                // Windows PHP, where waiting for a process counts toward max_execution_time.
                $limit = (int) ini_get('max_execution_time');
                if (! in_array(PHP_SAPI, ['cli', 'cli-server'], true) && $limit > 0 && $limit < 60 && function_exists('set_time_limit')) {
                    set_time_limit(60);
                }
                // Laravel can omit Scoop's scan path from the Symfony child environment.
                $scan = getenv('PHP_INI_SCAN_DIR', true);
                $environment = $scan === false ? null : ['PHP_INI_SCAN_DIR' => $scan];
                // Windows needs SystemRoot for Winsock and a writable temp path for IPC.
                if (PHP_OS_FAMILY === 'Windows') {
                    $root = getenv('SystemRoot', true);
                    if ($root !== false && $root !== '') {
                        $environment['SystemRoot'] = $root;
                        // PHP looks up cmd.exe on PATH when MadelineProto starts its IPC worker.
                        $environment['PATH'] = $root.'\\System32';
                    }
                    $environment['TEMP'] = $environment['TMP'] = sys_get_temp_dir();
                }
                $stage = 'process_prepare';
                $process = new Process($command, $session, $environment,
                    json_encode(compact('token', 'method', 'parameters', 'configuration', 'session'), JSON_THROW_ON_ERROR), 45);
                $stage = 'process_run';
                $process->run();
                $exitCode = $process->getExitCode();
                $stage = 'output_validation';
                $result = json_decode($process->getOutput(), true);
                if (! $process->isSuccessful() || ! is_array($result) || ! isset($result['ok'], $result['code'])) {
                    throw new RuntimeException(TelegramRuntimeFailure::workerFailure(
                        $process->getErrorOutput().' '.$process->getOutput()
                    ));
                }
                if (! $result['ok']) {
                    $reported = $result['failure'] ?? null;
                    $safeFailures = [
                        'config_timeout', 'api_credentials_invalid', 'bot_token_invalid', 'rate_limited',
                        'ipc_unavailable', 'runtime_incompatible', 'session_unavailable', 'network_failed',
                        'initialization_failed', 'login_failed', 'runtime_missing_extensions',
                    ];
                    self::recordWorkerFailure('worker_response',
                        in_array($reported, $safeFailures, true) ? $reported : 'worker_reported_failure', $exitCode);
                }
                if ($method === 'getPairingUpdates' && $result['ok']) {
                    $counts = [];
                    foreach (['new_messages', 'other_updates', 'pairing_commands', 'matched'] as $key) {
                        $count = $result['pairing_counts'][$key] ?? null;
                        if (is_int($count) && $count >= 0) { $counts[$key] = $count; }
                    }
                    if (count($counts) === 4) {
                        $counts['code_matched'] = $counts['matched'] > 0;
                        $counts['peer_types'] = [];
                        foreach (TelegramUpdateNormalizer::PEER_TYPES as $type) {
                            $count = $result['pairing_counts']['peer_types'][$type] ?? null;
                            if (is_int($count) && $count > 0) { $counts['peer_types'][$type] = $count; }
                        }
                        $counts['rejected'] = [];
                        foreach (TelegramUpdateNormalizer::REJECTION_REASONS as $reason) {
                            $count = $result['pairing_counts']['rejected'][$reason] ?? null;
                            if (is_int($count) && $count > 0) { $counts['rejected'][$reason] = $count; }
                        }
                        $counts['message_previews'] = [];
                        foreach (TelegramUpdateNormalizer::MESSAGE_PREVIEWS as $preview) {
                            $count = $result['pairing_counts']['message_previews'][$preview] ?? null;
                            if (is_int($count) && $count > 0) { $counts['message_previews'][$preview] = $count; }
                        }
                        $counts['code_previews'] = [];
                        $fragments = $result['pairing_counts']['code_previews'] ?? [];
                        if (is_array($fragments)) {
                            foreach (array_slice($fragments, 0, 3) as $fragment) {
                                if (is_string($fragment) && preg_match('~\A[a-f0-9]{3}\.{3}[a-f0-9]{3}\z~i', $fragment)) {
                                    $counts['code_previews'][] = $fragment;
                                }
                            }
                        }
                        // The standard production channel may filter out informational logs.
                        try {
                            Log::build(['driver' => 'daily', 'path' => storage_path('logs/telegram-pairing.log'),
                                'level' => 'info', 'days' => 7])->info('Telegram pairing poll', $counts);
                        } catch (\Throwable) {
                            // Diagnostics must not prevent pairing.
                        }
                    }
                }
                unset($result['pairing_counts']);
                return $result;
            });
        } catch (\Throwable $error) {
            $failure = $error instanceof ProcessTimedOutException ? 'telegram_worker_timeout'
                : TelegramRuntimeFailure::workerFailure($error->getMessage());
            if ($error instanceof RuntimeException && in_array($error->getMessage(), [
                'telegram_php_cli_unavailable', 'telegram_php_ini_unavailable', 'telegram_session_unavailable',
                'telegram_worker_permission', 'telegram_worker_execution_disabled', 'telegram_worker_bootstrap',
                'telegram_worker_temp_unavailable',
            ], true)) {
                $failure = $error->getMessage();
            }
            self::recordWorkerFailure($stage, $failure, $exitCode);
            throw new RuntimeException($failure);
        }
    }

    private static function recordWorkerFailure(string $stage, string $failure, ?int $exitCode): void
    {
        // Never include exception messages, process output, arguments or configuration.
        try {
            if (! Cache::add('telegram-worker-diagnostic:'.$stage.':'.$failure, true, 60)) {
                return;
            }
        } catch (\Throwable) {
            // Still report the failure if the cache itself is unavailable.
        }
        try {
            Log::error('Telegram worker failed', [
                'stage' => $stage,
                'failure' => $failure,
                'exit_code' => $exitCode,
                'web_sapi' => PHP_SAPI,
                'temp_writable' => is_writable(sys_get_temp_dir()),
            ]);
        } catch (\Throwable) {
            // A logging failure must not replace the original transport failure.
        }
    }

    public function sendVoiceFile(string $token, string $chatId, $stream): array
    {
        $bytes = stream_get_contents($stream, 20 * 1024 * 1024 + 1);
        if ($bytes === false || strlen($bytes) > 20 * 1024 * 1024) {
            return ['ok' => false, 'result' => null, 'code' => 413, 'retry_after' => 0];
        }
        return $this->request($token, 'sendDocument', ['chat_id' => $chatId, 'audio' => base64_encode($bytes)]);
    }
}
