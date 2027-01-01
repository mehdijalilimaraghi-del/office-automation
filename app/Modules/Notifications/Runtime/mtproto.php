<?php

declare(strict_types=1);

// Private CLI entry. Credentials arrive through stdin, never process arguments.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
ini_set('display_errors', '0');
ini_set('log_errors', '0');
ob_start();
$root = dirname(__DIR__, 4);
require_once $root.'/app/Modules/Notifications/Services/TelegramRuntimeRequirements.php';

use App\Modules\Notifications\Services\TelegramRuntimeRequirements;

$missing = TelegramRuntimeRequirements::missingExtensions();
if ($missing !== []) {
    ob_end_clean();
    fwrite(STDOUT, json_encode(['ok' => false, 'result' => null, 'code' => 503, 'retry_after' => 0,
        'failure' => 'runtime_missing_extensions', 'missing_extensions' => $missing, 'reference' => 'TG3-SET-PHP-0'], JSON_THROW_ON_ERROR));
    exit;
}
require $root.'/vendor/autoload.php';

use danog\MadelineProto\API;
use danog\MadelineProto\Settings;
use danog\MadelineProto\Stream\MTProtoTransport\ObfuscatedStream;
use App\Modules\Notifications\Services\TelegramRuntimeFailure;
use App\Modules\Notifications\Services\TelegramRuntimeLogger;
use App\Modules\Notifications\Services\TelegramUpdateNormalizer;
use App\Modules\Notifications\Services\TelegramUpdateState;

$result = ['ok' => false, 'result' => null, 'code' => 503, 'retry_after' => 0];
$stage = 'settings';
try {
    $input = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
    $config = $input['configuration'];
    $settings = new Settings;
    $settings->getAppInfo()->setApiId((int) $config['api_id'])->setApiHash($config['api_hash'])->setShowPrompt(false);
    TelegramRuntimeLogger::configure($settings->getLogger());
    $settings->getConnection()->setTimeout(8)->setRetry(false)->setDirectFallback(false);
    $settings->getRPC()->setFloodTimeout(0)->setRpcDropTimeout(20);
    if (! empty($config['proxy_host'])) {
        $settings->getConnection()->addProxy(ObfuscatedStream::class, [
            'address' => $config['proxy_host'], 'port' => (int) $config['proxy_port'], 'secret' => $config['proxy_secret'],
        ]);
    }
    $stage = 'initialization';
    $api = new API($input['session'].'/bot', $settings);
    $stage = 'login';
    $api->botLogin($input['token']);
    $stage = 'request';
    $parameters = $input['parameters'];
    $value = match ($input['method']) {
        'getMe' => $api->getSelf(),
        'getUpdates' => $api->getUpdates(['offset' => (int) ($parameters['offset'] ?? 0), 'limit' => 100, 'timeout' => 1]),
        'getPairingState' => $api->updates->getState(),
        'getPairingUpdates' => (static function () use ($api, $parameters): array {
            $state = TelegramUpdateState::validate($parameters['state'] ?? null);
            $codeHash = $parameters['code_hash'] ?? null;
            if ($state === null || ! is_string($codeHash) || ! preg_match('/\A[a-f0-9]{64}\z/', $codeHash)) {
                throw new RuntimeException('invalid_pairing_state');
            }
            $messages = [];
            for ($page = 0; $page < 8; $page++) {
                $difference = $api->updates->getDifference(pts: $state['pts'], date: $state['date'], qts: $state['qts']);
                $type = $difference['_'] ?? '';
                if ($type === 'updates.differenceEmpty') { return $messages; }
                if (! in_array($type, ['updates.difference', 'updates.differenceSlice'], true)) {
                    throw new RuntimeException('pairing_difference_unavailable');
                }
                foreach ($difference['new_messages'] ?? [] as $message) {
                    if (! is_array($message) || ! is_string($message['message'] ?? null)
                        || ! preg_match('/\A\/start(?:@[a-zA-Z0-9_]+)? ([a-f0-9]{48})\z/', trim($message['message']), $match)
                        || ! hash_equals($codeHash, hash('sha256', $match[1]))) {
                        continue;
                    }
                    $normalized = TelegramUpdateNormalizer::normalize(['update_id' => $message['id'] ?? 0,
                        'update' => ['_' => 'updateNewMessage', 'message' => $message]]);
                    if ($normalized !== null) { $messages[] = $normalized; }
                }
                if ($type === 'updates.difference') { return $messages; }
                $state = TelegramUpdateState::validate($difference['intermediate_state'] ?? null);
                if ($state === null) { throw new RuntimeException('invalid_pairing_state'); }
            }
            throw new RuntimeException('pairing_difference_unavailable');
        })(),
        'sendMessage' => $api->messages->sendMessage(peer: (int) $parameters['chat_id'], message: $parameters['text']),
        'sendDocument' => $api->sendDocument(peer: (int) $parameters['chat_id'],
            file: new \Amp\ByteStream\ReadableBuffer(base64_decode($parameters['audio'], true)),
            fileName: 'voicemail.wav', mimeType: 'audio/wav'),
        default => throw new \RuntimeException('unsupported_method'),
    };
    if ($input['method'] === 'getUpdates') {
        $value = array_values(array_filter(array_map(static function (array $update): array {
            // Keep the cursor for ignored updates without forwarding their content.
            return TelegramUpdateNormalizer::normalize($update) ?? ['update_id' => $update['update_id']];
        }, $value)));
    } elseif ($input['method'] === 'getPairingState') {
        $value = TelegramUpdateState::validate($value) ?? throw new RuntimeException('invalid_pairing_state');
    } elseif ($input['method'] === 'getPairingUpdates') {
        // Only validated private pairing commands leave the worker.
    } elseif ($input['method'] === 'getMe') {
        $value = ['username' => $value['username'] ?? null];
    } else {
        $value = ['accepted' => true];
    }
    $result = ['ok' => true, 'result' => $value, 'code' => 200, 'retry_after' => 0];
} catch (\danog\MadelineProto\RPCErrorException $error) {
    $code = (int) $error->getCode();
    $result['code'] = $code === 420 ? 429 : ($code >= 400 && $code <= 599 ? $code : 503);
    $result['retry_after'] = 60;
    $result['failure'] = TelegramRuntimeFailure::classify($error, $stage);
    $result['reference'] = TelegramRuntimeFailure::reference($error, $stage);
} catch (\Throwable $error) {
    $result['failure'] = TelegramRuntimeFailure::classify($error, $stage);
    $result['reference'] = TelegramRuntimeFailure::reference($error, $stage);
}
while (ob_get_level() > 0) { ob_end_clean(); }
fwrite(STDOUT, json_encode($result, JSON_THROW_ON_ERROR));
