<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Services;

use Illuminate\Support\Facades\Http;

final class TelegramBotHttpApi
{
    public function request(#[\SensitiveParameter] string $token, string $method, array $parameters = [], ?int $localPort = null, bool $mozilla = false): array
    {
        if (! in_array($method, ['getMe', 'getWebhookInfo', 'getUpdates', 'sendMessage', 'sendDocument'], true)) {
            throw new \RuntimeException('telegram_method_unsupported');
        }
        try {
            $client = Http::acceptJson()->withoutRedirecting()->connectTimeout(5)->timeout(25);
            if (PHP_OS_FAMILY === 'Windows' && extension_loaded('curl') && defined('CURLSSLOPT_NATIVE_CA')) {
                $client->withOptions(['curl' => [CURLOPT_SSL_OPTIONS => CURLSSLOPT_NATIVE_CA]]);
            }
            if ($mozilla) {
                try {
                    $client->withOptions(app(MozillaVpn::class)->proxyOptions());
                } catch (\Throwable) {
                    return ['ok' => false, 'result' => null, 'code' => 503, 'retry_after' => 0, 'failure' => 'mozilla_failed'];
                }
            } elseif ($localPort !== null) {
                if (! extension_loaded('curl') || $localPort < 1024 || $localPort > 65535) {
                    throw new \RuntimeException('local_proxy_unavailable');
                }
                $proxy = 'socks5h://127.0.0.1:'.$localPort;
                $client->withOptions(['proxy' => $proxy, 'curl' => [
                    CURLOPT_PROXY => $proxy, CURLOPT_NOPROXY => '', CURLOPT_PROXYTYPE => CURLPROXY_SOCKS5_HOSTNAME,
                ]]);
            }
            $url = 'https://api.telegram.org/bot'.$token.'/'.$method;
            if ($method === 'sendDocument') {
                $audio = base64_decode((string) ($parameters['audio'] ?? ''), true);
                if ($audio === false || strlen($audio) > 20 * 1024 * 1024) {
                    return ['ok' => false, 'result' => null, 'code' => 413, 'retry_after' => 0];
                }
                $response = $client->attach('document', $audio, 'voicemail.wav', ['Content-Type' => 'audio/wav'])
                    ->post($url, ['chat_id' => $parameters['chat_id']]);
            } elseif (in_array($method, ['getMe', 'getWebhookInfo'], true)) {
                $response = $client->get($url);
            } else {
                $response = $client->post($url, $parameters);
            }
            $body = $response->json();
            if (! is_array($body) || ! is_bool($body['ok'] ?? null) || ($body['ok'] && ! $response->successful())) {
                return ['ok' => false, 'result' => null, 'code' => 503, 'retry_after' => 0, 'failure' => 'network_failed'];
            }
            $code = $body['ok'] ? 200 : (int) ($body['error_code'] ?? $response->status());
            return ['ok' => $body['ok'], 'result' => $body['result'] ?? null, 'code' => $code,
                'retry_after' => (int) ($body['parameters']['retry_after'] ?? 0),
                ...($code === 401 ? ['failure' => 'bot_token_invalid'] : [])];
        } catch (\Throwable) {
            // HTTP exceptions can contain the bot token in the URL. Never expose them.
            return ['ok' => false, 'result' => null, 'code' => 503, 'retry_after' => 0, 'failure' => 'network_failed'];
        }
    }
}
