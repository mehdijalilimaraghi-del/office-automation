<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Services;

final class TelegramUpdateNormalizer
{
    public const REJECTION_REASONS = [
        'invalid_update', 'invalid_message', 'outgoing', 'non_private_peer',
        'missing_text', 'sender_mismatch', 'invalid_peer_id', 'command_format', 'code_mismatch',
    ];
    public const PEER_TYPES = ['private_integer', 'non_positive_integer', 'private_object', 'other_object', 'missing', 'other'];

    private static function peerType(mixed $peer): string
    {
        return match (true) {
            is_int($peer) && $peer > 0 => 'private_integer',
            is_int($peer) => 'non_positive_integer',
            is_array($peer) && ($peer['_'] ?? null) === 'peerUser' => 'private_object',
            is_array($peer) => 'other_object',
            $peer === null => 'missing',
            default => 'other',
        };
    }

    private static function privatePeerId(mixed $peer): int|string|null
    {
        $id = match (self::peerType($peer)) {
            'private_integer' => $peer,
            'private_object' => $peer['user_id'] ?? null,
            default => null,
        };
        return (is_int($id) || is_string($id)) && preg_match('/\A[1-9][0-9]{0,15}\z/', (string) $id) ? $id : null;
    }

    public const MESSAGE_PREVIEWS = [
        '[no text]', '[text redacted]', '/start', '/start [48 hex characters]',
        '/start [argument redacted]', '/start [nonstandard separator]',
    ];

    private static function messagePreview(mixed $text): string
    {
        if (! is_string($text) || trim($text) === '') { return '[no text]'; }
        if (! preg_match('~\A/start(?:@[a-zA-Z0-9_]+)?(?=\s|\z)(.*)\z~us', trim($text), $parts)) {
            return '[text redacted]';
        }
        $suffix = $parts[1];
        if ($suffix === '') { return '/start'; }
        if (! str_starts_with($suffix, ' ') || preg_match('~\A \s~u', $suffix)) {
            return '/start [nonstandard separator]';
        }
        return preg_match('~\A [a-f0-9]{48}\z~i', $suffix)
            ? '/start [48 hex characters]' : '/start [argument redacted]';
    }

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
                $peerType = self::peerType($message['peer_id'] ?? null);
                $counts['peer_types'][$peerType] = ($counts['peer_types'][$peerType] ?? 0) + 1;
                $preview = self::messagePreview($message['message'] ?? null);
                $counts['message_previews'][$preview] = ($counts['message_previews'][$preview] ?? 0) + 1;
                if ($preview === '/start [48 hex characters]'
                    && count($counts['code_previews'] ?? []) < 3
                    && preg_match('~ ([a-f0-9]{48})\z~i', trim($message['message']), $receivedCode)) {
                    $fragment = substr($receivedCode[1], 0, 3).'...'.substr($receivedCode[1], -3);
                    if (! in_array($fragment, $counts['code_previews'] ?? [], true)) {
                        $counts['code_previews'][] = $fragment;
                    }
                }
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
            ! in_array(self::peerType($message['peer_id'] ?? null), ['private_integer', 'private_object'], true) => 'non_private_peer',
            ! is_string($message['message'] ?? null) => 'missing_text',
            default => null,
        };
        if ($reason !== null) { return null; }

        // Telegram may omit from_id in a private incoming message. In that case
        // peer_id identifies the other participant of this bot conversation.
        $peer = self::privatePeerId($message['peer_id']);
        if ($peer === null) {
            $reason = 'invalid_peer_id';
            return null;
        }
        $from = $message['from_id'] ?? null;
        if ($from !== null && (string) self::privatePeerId($from) !== (string) $peer) {
            $reason = 'sender_mismatch';
            return null;
        }
        return ['update_id' => (int) $update['update_id'], 'message' => [
            'text' => $message['message'], 'from' => ['id' => $peer, 'is_bot' => false],
            'chat' => ['id' => $peer, 'type' => 'private'],
        ]];
    }
}
