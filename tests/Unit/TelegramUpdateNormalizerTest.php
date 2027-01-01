<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Modules\Notifications\Services\TelegramUpdateNormalizer;
use PHPUnit\Framework\TestCase;

final class TelegramUpdateNormalizerTest extends TestCase
{
    public function test_pairing_scans_both_difference_sources_and_counts_only_private_commands(): void
    {
        $code = str_repeat('a', 48);
        $message = ['_' => 'message', 'peer_id' => ['_' => 'peerUser', 'user_id' => 123], 'message' => '/start '.$code];
        $counts = ['new_messages' => 0, 'other_updates' => 0, 'pairing_commands' => 0, 'matched' => 0];
        $matches = TelegramUpdateNormalizer::pairingMessages([
            'new_messages' => [array_replace($message, ['message' => '/start '.str_repeat('b', 48)])],
            'other_updates' => [
                ['_' => 'updateNewMessage', 'message' => $message],
                ['_' => 'updateNewMessage', 'message' => $message + ['out' => true]],
                ['_' => 'updateEditMessage', 'message' => $message],
            ],
        ], hash('sha256', $code), $counts);
        $this->assertCount(1, $matches);
        $this->assertSame(123, $matches[0]['message']['from']['id']);
        $this->assertSame(['new_messages' => 1, 'other_updates' => 2, 'pairing_commands' => 2, 'matched' => 1,
            'peer_types' => ['private_object' => 3],
            'message_previews' => ['/start [48 hex characters]' => 3],
            'code_previews' => ['bbb...bbb', 'aaa...aaa'],
            'rejected' => ['code_mismatch' => 1, 'outgoing' => 1]], $counts);
    }

    public function test_madelineproto_integer_peers_preserve_private_chat_validation(): void
    {
        $update = ['update_id' => 1, 'update' => ['_' => 'updateNewMessage', 'message' => [
            '_' => 'message', 'peer_id' => 123, 'from_id' => 123, 'message' => '/start example',
        ]]];
        $this->assertSame(123, TelegramUpdateNormalizer::normalize($update)['message']['chat']['id']);
        $update['update']['message']['from_id'] = 124;
        $this->assertNull(TelegramUpdateNormalizer::normalize($update, $reason));
        $this->assertSame('sender_mismatch', $reason);
        foreach ([-123, -1000000000123, 0, '123'] as $peer) {
            $update['update']['message']['peer_id'] = $peer;
            $this->assertNull(TelegramUpdateNormalizer::normalize($update, $reason));
            $this->assertSame('non_private_peer', $reason);
        }
    }

    public function test_incoming_private_message_can_omit_sender(): void
    {
        $update = ['update_id' => 4, 'update' => ['_' => 'updateNewMessage', 'message' => [
            '_' => 'message', 'peer_id' => ['_' => 'peerUser', 'user_id' => 12345], 'message' => '/start example',
        ]]];
        $normalized = TelegramUpdateNormalizer::normalize($update);
        $this->assertSame(12345, $normalized['message']['from']['id']);
        $this->assertSame('private', $normalized['message']['chat']['type']);
        $this->assertSame('/start example', $normalized['message']['text']);
        $update['update']['message']['from_id'] = ['_' => 'peerUser', 'user_id' => 54321];
        $this->assertNull(TelegramUpdateNormalizer::normalize($update));
    }

    public function test_outgoing_group_and_service_updates_are_not_pairing_messages(): void
    {
        $update = ['update_id' => 4, 'update' => ['_' => 'updateNewMessage', 'message' => [
            '_' => 'message', 'peer_id' => ['_' => 'peerUser', 'user_id' => 12345], 'message' => '/start example', 'out' => true,
        ]]];
        $this->assertNull(TelegramUpdateNormalizer::normalize($update));
        $update['update']['message']['out'] = false;
        $update['update']['message']['peer_id'] = ['_' => 'peerChat', 'chat_id' => 12];
        $this->assertNull(TelegramUpdateNormalizer::normalize($update));
        $update['update']['message']['peer_id'] = ['_' => 'peerUser', 'user_id' => 12345];
        $update['update']['message']['_'] = 'messageService';
        $this->assertNull(TelegramUpdateNormalizer::normalize($update));
    }
}
