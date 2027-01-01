<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Modules\Notifications\Services\TelegramUpdateNormalizer;
use PHPUnit\Framework\TestCase;

final class TelegramUpdateNormalizerTest extends TestCase
{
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
