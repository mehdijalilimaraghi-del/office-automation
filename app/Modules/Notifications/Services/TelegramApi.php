<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Services;

use App\Modules\Notifications\Models\TelegramBot;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\Process\Process;
use RuntimeException;

class TelegramApi
{
    private ?array $configuration = null;

    public function usingConfiguration(array $configuration): static
    {
        $copy = clone $this;
        $copy->configuration = $configuration;
        return $copy;
    }

    public function request(string $token, string $method, array $parameters = []): array
    {
        if ($method === 'getWebhookInfo') {
            // Native MTProto receives updates independently of the HTTP Bot API webhook.
            return ['ok' => true, 'result' => ['url' => ''], 'code' => 200, 'retry_after' => 0];
        }
        if (! in_array($method, ['getMe', 'getUpdates', 'sendMessage', 'sendDocument'], true)) {
            throw new RuntimeException('telegram_method_unsupported');
        }
        $configuration = $this->configuration ?? TelegramBot::query()->find(1)?->transport_config ?? [];
        $key = hash_hmac('sha256', $token.json_encode($configuration), (string) config('app.key'));
        $session = storage_path('app/private/telegram/'.$key);
        if (! is_dir($session) && ! mkdir($session, 0700, true) && ! is_dir($session)) {
            throw new RuntimeException('telegram_session_unavailable');
        }
        try {
            return Cache::lock('telegram-session-'.$key, 120)->block(3, function () use ($token, $method, $parameters, $configuration, $session): array {
                $php = PHP_SAPI === 'cli' ? PHP_BINARY : PHP_BINDIR.DIRECTORY_SEPARATOR.(PHP_OS_FAMILY === 'Windows' ? 'php.exe' : 'php');
                $process = new Process([$php, base_path('app/Modules/Notifications/Runtime/mtproto.php')], $session, null,
                    json_encode(compact('token', 'method', 'parameters', 'configuration', 'session'), JSON_THROW_ON_ERROR), 45);
                $process->run();
                $result = json_decode($process->getOutput(), true);
                if (! $process->isSuccessful() || ! is_array($result) || ! isset($result['ok'], $result['code'])) {
                    throw new RuntimeException('telegram_transport_unconfirmed');
                }
                return $result;
            });
        } catch (\Throwable) {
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
