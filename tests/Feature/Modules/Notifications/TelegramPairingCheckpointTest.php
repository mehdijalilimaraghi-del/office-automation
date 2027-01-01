<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Notifications;

use App\Models\User;
use App\Modules\Notifications\Models\TelegramBot;
use App\Modules\Notifications\Services\TelegramApi;
use App\Modules\Notifications\Services\TelegramConnections;
use App\Modules\Notifications\Services\TelegramDelivery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class TelegramPairingCheckpointTest extends TestCase
{
    use RefreshDatabase;

    public function test_proxy_pairing_replays_from_the_checkpoint_taken_before_code_creation(): void
    {
        TelegramBot::create(['id' => 1, 'token' => '123:test', 'username' => 'TestBot', 'revision' => 1,
            'enabled' => true, 'transport_config' => ['use_proxy' => true]]);
        $api = new class extends TelegramApi {
            public string $command = '';
            public function request(string $token, string $method, array $parameters = []): array
            {
                if ($method === 'getPairingState') { return ['ok' => true, 'result' => ['pts' => 12, 'date' => 34, 'qts' => 0]]; }
                if ($method === 'getPairingUpdates' && $parameters['state'] === ['pts' => 12, 'date' => 34, 'qts' => 0]) {
                    return ['ok' => true, 'result' => [['message' => ['text' => $this->command,
                        'from' => ['id' => 12345, 'is_bot' => false], 'chat' => ['id' => 12345, 'type' => 'private']]]]];
                }
                throw new \RuntimeException('unexpected_request');
            }
        };
        $this->app->instance(TelegramApi::class, $api);
        $user = User::factory()->create();
        $code = app(TelegramConnections::class)->issueCode($user);
        $this->assertNotNull(DB::table('telegram_pairing_codes')->where('user_id', $user->id)->value('mtproto_state'));
        $api->command = '/start '.$code;
        app(TelegramDelivery::class)->pollForUser($user->id);
        $this->assertDatabaseHas('telegram_links', ['user_id' => $user->id]);
        $this->assertDatabaseMissing('telegram_pairing_codes', ['user_id' => $user->id]);
    }

    public function test_unavailable_checkpoint_does_not_issue_a_code(): void
    {
        TelegramBot::create(['id' => 1, 'token' => '123:test', 'username' => 'TestBot', 'revision' => 1,
            'enabled' => true, 'transport_config' => ['use_proxy' => true]]);
        $this->app->instance(TelegramApi::class, new class extends TelegramApi {
            public function request(string $token, string $method, array $parameters = []): array { return ['ok' => false]; }
        });
        try {
            app(TelegramConnections::class)->issueCode(User::factory()->create());
            $this->fail('A code must not be issued without a checkpoint.');
        } catch (\Illuminate\Validation\ValidationException) {
            $this->assertDatabaseCount('telegram_pairing_codes', 0);
        }
    }
}
