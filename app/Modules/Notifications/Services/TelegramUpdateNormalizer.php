<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Services;

final class TelegramUpdateNormalizer
{
    public const REJECTION_REASONS = [
        'invalid_update', 'invalid_message', 'outgoing', 'non_private_peer',
        'missing_text', 'sender_mismatch', 'invalid_peer_id', 'command_format', 'code_mismatch',
    ];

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
                if (! is_array($message)) {
                    $counts['rejected']['invalid_message'] = ($counts['rejected']['invalid_message'] ?? 0) + 1;
                    continue;
                }
                $counts[$source]++;
                $normalized = self::normalize(['update_id' => $message['id'] ?? 0,
                    'update' => ['_' => 'updateNewMessage', 'message' => $message]], $reason);
                if ($normalized === null) {
                    $counts['rejected'][$reason] = ($counts['rejected'][$reason] ?? 0) + 1;
                    continue;
                }
                if (! preg_match('~\A/start(?:@[a-zA-Z0-9_]+)? ([a-f0-9]{48})\z~', trim($normalized['message']['text']), $match)) {
                    $counts['rejected']['command_format'] = ($counts['rejected']['command_format'] ?? 0) + 1;
                    continue;
                }
                $counts['pairing_commands']++;
                if (hash_equals($codeHash, hash('sha256', $match[1]))) {
                    $counts['matched']++;
                    $matches[] = $normalized;
                } else {
                    $counts['rejected']['code_mismatch'] = ($counts['rejected']['code_mismatch'] ?? 0) + 1;
                }
            }
        }
        return $matches;
    }

    /** Convert incoming MTProto private messages to the shape used by pairing. */
    public static function normalize(array $update, ?string &$reason = null): ?array
    {
        $raw = $update['update'] ?? null;
        $message = is_array($raw) ? ($raw['message'] ?? null) : null;
        $reason = match (true) {
            ! isset($update['update_id']) || ! is_numeric($update['update_id'])
                || ($raw['_'] ?? '') !== 'updateNewMessage' => 'invalid_update',
            ! is_array($message) || ($message['_'] ?? '') !== 'message' => 'invalid_message',
            (bool) ($message['out'] ?? false) => 'outgoing',
            ! is_array($message['peer_id'] ?? null) || ($message['peer_id']['_'] ?? '') !== 'peerUser' => 'non_private_peer',
            ! is_string($message['message'] ?? null) => 'missing_text',
            default => null,
        };
        if ($reason !== null) { return null; }

        // Telegram may omit from_id in a private incoming message. In that case
        // peer_id identifies the other participant of this bot conversation.
        $peer = $message['peer_id']['user_id'] ?? null;
        $from = $message['from_id'] ?? null;
        if ($from !== null && (! is_array($from) || ($from['_'] ?? '') !== 'peerUser'
            || (string) ($from['user_id'] ?? '') !== (string) $peer)) {
            $reason = 'sender_mismatch';
            return null;
        }
        if (! is_scalar($peer) || ! preg_match('/\A[1-9][0-9]{0,15}\z/', (string) $peer)) {
            $reason = 'invalid_peer_id';
            return null;
        }

        return ['update_id' => (int) $update['update_id'], 'message' => [
            'text' => $message['message'], 'from' => ['id' => $peer, 'is_bot' => false],
            'chat' => ['id' => $peer, 'type' => 'private'],
        ]];
    }
}
