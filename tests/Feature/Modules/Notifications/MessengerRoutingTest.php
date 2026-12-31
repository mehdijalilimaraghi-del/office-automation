<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Notifications;

use App\Models\User;
use App\Modules\Notifications\Models\BaleBot;
use App\Modules\Notifications\Models\TelegramBot;
use App\Modules\Notifications\Notifications\ReminderNotification;
use App\Modules\Notifications\Services\BaleConnections;
use App\Modules\Notifications\Services\BaleDelivery;
use App\Modules\Notifications\Services\MessengerRouting;
use App\Modules\Notifications\Services\TelegramApi;
use App\Modules\Notifications\Services\TelegramConnections;
use App\Modules\Notifications\Services\TelegramDelivery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class MessengerRoutingTest extends TestCase
{
    use RefreshDatabase;

    public function test_tls_failure_is_reported_without_exposing_the_token(): void
    {
        Http::fake(fn () => throw new \RuntimeException('cURL error 60: synthetic certificate failure'));
        try {
            app(BaleConnections::class)->configure('123:PrivateTestToken', true);
            $this->fail('Expected a certificate validation error.');
        } catch (ValidationException $error) {
            $this->assertStringContainsString('گواهی امنیتی', $error->errors()['bot_token'][0]);
            $this->assertStringNotContainsString('PrivateTestToken', json_encode($error->errors()));
        }
    }

    public function test_telegram_transport_failure_is_not_reported_as_an_invalid_token(): void
    {
        $this->app->instance(TelegramApi::class, new class extends TelegramApi {
            public function request(string $token, string $method, array $parameters = []): array
            {
                return ['ok' => false, 'result' => null, 'code' => 503, 'retry_after' => 0];
            }
        });
        try {
            app(TelegramConnections::class)->configure('123:PrivateTestToken', true, ['api_id' => 123]);
            $this->fail('Expected a transport validation error.');
        } catch (ValidationException $error) {
            $this->assertStringContainsString('شبکه', $error->errors()['bot_token'][0]);
        }
    }

    private function connect(User $user, string $provider): void
    {
        $service = $provider === 'bale' ? app(BaleConnections::class) : app(TelegramConnections::class);
        $code = $service->issueCode($user);
        $service->acceptUpdate(['message' => ['text' => '/start '.$code, 'from' => ['id' => 12345, 'is_bot' => false],
            'chat' => ['id' => 12345, 'type' => 'private']]], 1);
        $service->preferences($user, ['notifications' => true, 'reminders' => true, 'calls' => true, 'previews' => false, 'voice_files' => false]);
    }

    public function test_modes_follow_connected_accounts_and_fallback_on_rejected_telegram(): void
    {
        Http::preventStrayRequests();
        Http::fake(fn () => Http::response(['ok' => true, 'result' => []]));
        BaleBot::create(['id' => 1, 'token' => '123:test', 'username' => 'BaleBot', 'revision' => 1, 'enabled' => true]);
        TelegramBot::create(['id' => 1, 'token' => '123:test', 'username' => 'TelegramBot', 'revision' => 1, 'enabled' => true]);
        $user = User::factory()->create();
        $routing = app(MessengerRouting::class);
        $this->assertSame([], $routing->state($user)['options']);
        $this->connect($user, 'bale');
        $this->assertSame(['bale'], $routing->state($user)['options']);
        try { $routing->save($user, 'both'); $this->fail('Unconnected mode accepted'); }
        catch (ValidationException) { $this->assertTrue(true); }
        $this->connect($user, 'telegram');
        $this->assertSame(['telegram', 'bale', 'both', 'telegram_first'], $routing->state($user)['options']);
        $routing->save($user, 'telegram_first');
        $api = \Mockery::mock(TelegramApi::class);
        $api->shouldReceive('request')->withArgs(fn ($token, $method) => $method === 'sendMessage')
            ->twice()->andReturn(['ok' => false, 'code' => 403, 'retry_after' => 0],
                ['ok' => false, 'code' => 503, 'retry_after' => 0]);
        $this->app->instance(TelegramApi::class, $api);
        $user->notify(new ReminderNotification(['type' => 'chat_message', 'title' => 'پیام']));
        $this->assertDatabaseHas('bale_deliveries', ['status' => 'waiting_telegram']);
        app(TelegramDelivery::class)->dispatch();
        app(BaleDelivery::class)->dispatch();
        $this->assertDatabaseHas('telegram_deliveries', ['status' => 'failed']);
        $this->assertDatabaseHas('bale_deliveries', ['status' => 'sent']);
        Http::assertSentCount(1);

        $user->notify(new ReminderNotification(['type' => 'chat_message', 'title' => 'پیام دوم']));
        app(TelegramDelivery::class)->dispatch();
        app(BaleDelivery::class)->dispatch();
        $this->assertDatabaseHas('telegram_deliveries', ['status' => 'unknown']);
        $this->assertDatabaseHas('bale_deliveries', ['status' => 'skipped']);
        Http::assertSentCount(1);
    }

    public function test_telegram_settings_protect_secrets_and_validate_proxy(): void
    {
        $this->seed(\Database\Seeders\CorePermissionSeeder::class);
        $admin = User::factory()->create();
        $role = \App\Core\Roles\Models\Role::query()->create(['name' => 'Settings operator', 'code' => 'telegram-settings-test', 'is_active' => true, 'is_system' => false]);
        $role->permissions()->attach(\App\Core\Permissions\Models\Permission::query()->where('code', 'settings.manage')->firstOrFail()->id, ['scope' => 'organization']);
        $admin->roles()->attach($role);
        $this->app->instance(TelegramApi::class, new class extends TelegramApi {
            public function request(string $token, string $method, array $parameters = []): array
            {
                return ['ok' => true, 'result' => $method === 'getMe' ? ['username' => 'TestBot'] : ['url' => ''], 'code' => 200, 'retry_after' => 0];
            }
        });
        $payload = ['bot_token' => '123:TestToken', 'enabled' => true, 'api_id' => 123,
            'api_hash' => str_repeat('a', 32), 'proxy_host' => 'proxy.example', 'proxy_port' => 443, 'proxy_secret' => str_repeat('b', 32)];
        $this->actingAs($admin)->put(route('telegram.settings.update'), $payload)->assertRedirect();
        $this->get(route('telegram.settings.edit'))->assertOk()->assertInertia(fn ($page) => $page
            ->component('Core/Settings/Telegram')->where('bot.has_api_hash', true)->missing('bot.api_hash')->missing('bot.proxy_secret'));
        $raw = DB::table('telegram_bots')->value('transport_config');
        $this->assertStringNotContainsString($payload['api_hash'], $raw);
        $this->assertStringNotContainsString($payload['proxy_secret'], $raw);
        $payload['proxy_secret'] = 'bad';
        $this->put(route('telegram.settings.update'), $payload)->assertSessionHasErrors('proxy_secret');
        $this->actingAs(User::factory()->create())->get(route('telegram.settings.edit'))->assertForbidden();
    }
}
