<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Services;

use App\Modules\Notifications\Models\TelegramBot;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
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
        $local = self::usesProxy($configuration) && ($configuration['proxy_type'] ?? '') === 'firefox';
        $mozilla = self::usesProxy($configuration) && ($configuration['proxy_type'] ?? '') === 'mozilla';
        if (! self::usesProxy($configuration) || $local || $mozilla) {
            if ($this->configuration === null) {
                $current = TelegramBot::query()->find(1);
                if (! $current?->enabled || ! hash_equals($current->token, $token)
                    || ($current->transport_config ?? []) !== $configuration) {
                    throw new RuntimeException('telegram_transport_unconfirmed');
                }
            }
            return app(TelegramBotHttpApi::class)->request($token, $method, $parameters, $local ? (int) ($configuration['local_port'] ?? 1080) : null, $mozilla);
        }
        if ($method === 'getWebhookInfo') {
            // Native MTProto receives updates independently of the HTTP Bot API webhook.
            return ['ok' => true, 'result' => ['url' => ''], 'code' => 200, 'retry_after' => 0];
        }
        if (! in_array($method, ['getMe', 'getUpdates', 'sendMessage', 'sendDocument'], true)) {
            throw new RuntimeException('telegram_method_unsupported');
        }
        $key = $this->sessionKey($token, $configuration);
        $session = storage_path('app/private/telegram/'.$key);
        try {
            return Cache::lock('telegram-session-'.$key, 120)->block(3, function () use ($token, $method, $parameters, $configuration, $session): array {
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
                $process = new Process($command, $session, $environment,
                    json_encode(compact('token', 'method', 'parameters', 'configuration', 'session'), JSON_THROW_ON_ERROR), 45);
                $process->run();
                $result = json_decode($process->getOutput(), true);
                if (! $process->isSuccessful() || ! is_array($result) || ! isset($result['ok'], $result['code'])) {
                    throw new RuntimeException('telegram_transport_unconfirmed');
                }
                return $result;
            });
        } catch (ProcessTimedOutException) {
            throw new RuntimeException('telegram_worker_timeout');
        } catch (\Throwable $error) {
            if ($error instanceof RuntimeException && in_array($error->getMessage(), ['telegram_php_cli_unavailable', 'telegram_php_ini_unavailable', 'telegram_session_unavailable'], true)) {
                throw $error;
            }
            throw new RuntimeException('telegram_transport_unconfirmed');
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
