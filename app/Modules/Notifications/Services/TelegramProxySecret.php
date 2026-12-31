<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Services;

use danog\MadelineProto\Stream\MTProtoTransport\ObfuscatedStream;

final class TelegramProxySecret
{
    public static function normalize(#[\SensitiveParameter] string $secret): ?string
    {
        $secret = trim($secret);
        // Accept encoded secrets only. MadelineProto also accepts raw 16-byte keys.
        if (strlen($secret) < 22 || strlen($secret) > 600
            || ! preg_match('/\A[A-Za-z0-9+\/_-]+={0,2}\z/', $secret)) {
            return null;
        }

        // Match MadelineProto's hex-first decoding without constructing its
        // logging exceptions for invalid user input.
        $bytes = preg_match('/\A(?:[a-fA-F0-9]{2})+\z/', $secret)
            ? hex2bin($secret)
            : base64_decode(strtr($secret, '-_', '+/'), true);
        if ($bytes === false) {
            return null;
        }

        $length = strlen($bytes);
        $valid = $length === 16
            || ($length === 17 && $bytes[0] === "\xdd")
            || ($length >= 18 && $length <= 17 + ObfuscatedStream::MAX_DOMAIN_LENGTH && $bytes[0] === "\xee");

        // Keep one representation for equivalent links and stable session keys.
        return $valid ? bin2hex($bytes) : null;
    }
}
