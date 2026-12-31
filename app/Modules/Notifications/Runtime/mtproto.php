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
use danog\MadelineProto\Logger;
use danog\MadelineProto\Stream\MTProtoTransport\ObfuscatedStream;
use App\Modules\Notifications\Services\TelegramRuntimeFailure;

$result = ['ok' => false, 'result' => null, 'code' => 503, 'retry_after' => 0];
$stage = 'settings';
try {
    $input = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
    $config = $input['configuration'];
    $settings = new Settings;
    $settings->getAppInfo()->setApiId((int) $config['api_id'])->setApiHash($config['api_hash'])->setShowPrompt(false);
    $settings->getLogger()->setType(Logger::FILE_LOGGER)->setExtra(PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null');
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
        'sendMessage' => $api->messages->sendMessage(peer: (int) $parameters['chat_id'], message: $parameters['text']),
        'sendDocument' => $api->sendDocument(peer: (int) $parameters['chat_id'],
            file: new \Amp\ByteStream\ReadableBuffer(base64_decode($parameters['audio'], true)),
            fileName: 'voicemail.wav', mimeType: 'audio/wav'),
        default => throw new \RuntimeException('unsupported_method'),
    };
    if ($input['method'] === 'getUpdates') {
        $value = array_map(static function (array $update): array {
            $message = $update['update']['message'] ?? [];
            $sender = $message['from_id']['user_id'] ?? null;
            $private = ($message['peer_id']['_'] ?? '') === 'peerUser' && ! ($message['out'] ?? false);
            return ['update_id' => $update['update_id'], 'message' => [
                'text' => $message['message'] ?? '', 'from' => ['id' => $sender, 'is_bot' => false],
                'chat' => ['id' => $sender, 'type' => $private ? 'private' : 'group'],
            ]];
        }, $value);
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
