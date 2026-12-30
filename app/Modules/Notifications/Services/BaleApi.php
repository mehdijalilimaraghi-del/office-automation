<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Services;

use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

final class BaleApi
{
    /** @return array{ok: bool, result: mixed, code: int, retry_after: int} */
    public function request(string $token, string $method, array $parameters = []): array
    {
        if (! in_array($method, ['getMe', 'getWebhookInfo', 'getUpdates', 'sendMessage'], true)) {
            throw new RuntimeException('Unsupported Bale method.');
        }
        try {
            $response = Http::acceptJson()->withoutRedirecting()->connectTimeout(5)->timeout(15)
                ->post('https://tapi.bale.ai/bot'.$token.'/'.$method, $parameters);
            $body = $response->json();
            if (! is_array($body)) {
                throw new RuntimeException('invalid_response');
            }

            return ['ok' => $response->successful() && ($body['ok'] ?? false) === true,
                'result' => $body['result'] ?? null, 'code' => (int) ($body['error_code'] ?? $response->status()),
                'retry_after' => max(0, (int) ($body['parameters']['retry_after'] ?? 0))];
        } catch (Throwable) {
            // HTTP exceptions can contain the token in the URL. Never propagate or log them.
            throw new RuntimeException('bale_transport_unconfirmed');
        }
    }

    /** @param resource $stream */
    public function sendVoiceFile(string $token, string $chatId, $stream): array
    {
        try {
            $response = Http::acceptJson()->withoutRedirecting()->connectTimeout(5)->timeout(30)
                ->attach('document', $stream, 'voicemail.wav', ['Content-Type' => 'audio/wav'])
                ->post('https://tapi.bale.ai/bot'.$token.'/sendDocument', ['chat_id' => $chatId]);
            $body = $response->json();
            if (! is_array($body)) {
                throw new RuntimeException('invalid_response');
            }

            return ['ok' => $response->successful() && ($body['ok'] ?? false) === true,
                'code' => (int) ($body['error_code'] ?? $response->status()),
                'retry_after' => max(0, (int) ($body['parameters']['retry_after'] ?? 0))];
        } catch (Throwable) {
            throw new RuntimeException('bale_transport_unconfirmed');
        }
    }
}
