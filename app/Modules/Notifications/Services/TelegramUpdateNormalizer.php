<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Services;

final class TelegramUpdateNormalizer
{
    public static function pairingMessages(array $difference, string $codeHash, array &$counts): array
    {
        $sources = ['new_messages' => $difference['new_messages'] ?? [], 'other_updates' => []];
        foreach ($difference['other_updates'] ?? [] as $update) {
            if (is_array($update) && ($update['_'] ?? null) === 'updateNewMessage') {
                $sources['other_updates'][] = $update['message'] ?? null;
            }
        }
        $matches = [];
        foreach ($sources as $source => $messages) {
            foreach ($messages as $message) {
                if (! is_array($message)) { continue; }
                $counts[$source]++;
                $normalized = self::normalize(['update_id' => $message['id'] ?? 0,
                    'update' => ['_' => 'updateNewMessage', 'message' => $message]]);
                if ($normalized === null) { continue; }
                if (! preg_match('~\A/start(?:@[a-zA-Z0-9_]+)? ([a-f0-9]{48})\z~', trim($normalized['message']['text']), $match)) {
                    continue;
                }
                $counts['pairing_commands']++;
                if (hash_equals($codeHash, hash('sha256', $match[1]))) {
                    $counts['matched']++;
                    $matches[] = $normalized;
                }
            }
        }
        return $matches;
    }

    /** Convert incoming MTProto private messages to the shape used by pairing. */
    public static function normalize(array $update): ?array
    {
        $raw = $update['update'] ?? null;
        $message = is_array($raw) ? ($raw['message'] ?? null) : null;
        if (! isset($update['update_id']) || ! is_numeric($update['update_id'])
            || ! is_array($message) || ($raw['_'] ?? '') !== 'updateNewMessage'
            || ($message['_'] ?? '') !== 'message' || ($message['out'] ?? false)
            || ($message['peer_id']['_'] ?? '') !== 'peerUser'
            || ! is_string($message['message'] ?? null)) {
            return null;
        }

        // Telegram may omit from_id in a private incoming message. In that case
        // peer_id identifies the other participant of this bot conversation.
        $peer = $message['peer_id']['user_id'] ?? null;
        $from = $message['from_id'] ?? null;
        if ($from !== null && (! is_array($from) || ($from['_'] ?? '') !== 'peerUser'
            || (string) ($from['user_id'] ?? '') !== (string) $peer)) {
            return null;
        }
        if (! is_scalar($peer) || ! preg_match('/\A[1-9][0-9]{0,15}\z/', (string) $peer)) {
            return null;
        }

        return ['update_id' => (int) $update['update_id'], 'message' => [
            'text' => $message['message'], 'from' => ['id' => $peer, 'is_bot' => false],
            'chat' => ['id' => $peer, 'type' => 'private'],
        ]];
    }
}
