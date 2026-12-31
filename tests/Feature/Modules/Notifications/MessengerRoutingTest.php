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
use App\Modules\Notifications\Services\TelegramProxySecret;
use App\Modules\Notifications\Services\TelegramRuntimeFailure;
use App\Modules\Notifications\Services\TelegramDelivery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;
use Illuminate\Http\Client\Request as HttpRequest;

class MessengerRoutingTest extends TestCase
{
    use RefreshDatabase;

    public function test_check_processes_pairing_and_test_sends_only_to_the_current_users_link(): void
    {
        BaleBot::create(['id' => 1, 'token' => '123:test', 'username' => 'BaleBot', 'revision' => 1, 'enabled' => true]);
        $user = User::factory()->create();
        $other = User::factory()->create();
        $code = app(BaleConnections::class)->issueCode($user);
        Http::preventStrayRequests();
        Http::fake(function (HttpRequest $request) use ($code) {
            if (str_ends_with($request->url(), '/getWebhookInfo')) {
                return Http::response(['ok' => true, 'result' => ['url' => '']]);
            }
            if (str_ends_with($request->url(), '/getUpdates')) {
                return Http::response(['ok' => true, 'result' => [['update_id' => 1, 'message' => [
                    'text' => '/start '.$code, 'from' => ['id' => 12345, 'is_bot' => false],
                    'chat' => ['id' => 12345, 'type' => 'private'],
                ]]]]);
            }

            return Http::response(['ok' => true, 'result' => []]);
        });
        $this->actingAs($user)->postJson(route('notifications.messenger.check', 'bale'))
            ->assertOk()->assertJsonPath('connected', true);
        $this->actingAs($other)->postJson(route('notifications.messenger.test', 'bale'))
            ->assertOk()->assertJsonPath('status', 'unconnected');
        $this->actingAs($user)->postJson(route('notifications.messenger.test', 'bale'), ['chat_id' => '99999'])
            ->assertOk()->assertJsonPath('status', 'sent');
        Http::assertSentCount(3);
        Http::assertSent(fn (HttpRequest $request) => str_ends_with($request->url(), '/sendMessage')
            && (string) $request['chat_id'] === '12345');
    }

    public function test_test_message_requires_authentication_and_reports_uncertain_delivery(): void
    {
        $this->postJson(route('notifications.messenger.test', 'bale'))->assertUnauthorized();
        BaleBot::create(['id' => 1, 'token' => '123:test', 'username' => 'BaleBot', 'revision' => 1, 'enabled' => true]);
        $user = User::factory()->create();
        $this->connect($user, 'bale');
        Http::fake(fn () => throw new \RuntimeException('private transport failure'));
        $this->actingAs($user)->postJson(route('notifications.messenger.test', 'bale'))
            ->assertOk()->assertJsonPath('status', 'unknown')->assertDontSee('private transport failure');
    }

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

    public function test_telegram_runtime_failures_are_classified_without_returning_secrets(): void
    {
        $this->assertSame('network_failed', TelegramRuntimeFailure::classify(
            new \RuntimeException('Connection refused private-value'), 'initialization'));
        $this->assertSame('config_timeout', TelegramRuntimeFailure::classify(
            new \RuntimeException('Operation timeout', 0, new \RuntimeException('Timeout while waiting for help.getConfig')), 'initialization'));
        $this->assertSame('ipc_unavailable', TelegramRuntimeFailure::classify(
            new \RuntimeException('Could not start IPC server!'), 'initialization'));
        $this->assertSame('runtime_incompatible', TelegramRuntimeFailure::classify(
            new \Error('Call to undefined method private-value'), 'settings'));
        $reference = TelegramRuntimeFailure::reference(new \RuntimeException('private-value'), 'initialization');
        $this->assertSame('TG3-INIT-PHPRuntimeException-0', $reference);
        $this->assertStringNotContainsString('private-value', $reference);
        $this->assertSame('api_credentials_invalid', TelegramRuntimeFailure::classify(
            new \RuntimeException('API_ID_INVALID'), 'login'));
        $this->assertSame('bot_token_invalid', TelegramRuntimeFailure::classify(
            new \RuntimeException('ACCESS_TOKEN_INVALID'), 'login'));
        $this->assertSame('session_unavailable', TelegramRuntimeFailure::classify(
            new \RuntimeException('Permission denied'), 'initialization'));
        $this->assertSame('initialization_failed', TelegramRuntimeFailure::classify(
            new \RuntimeException('unrecognized private-value'), 'initialization'));

        $this->app->instance(TelegramApi::class, new class extends TelegramApi {
            public function request(string $token, string $method, array $parameters = []): array
            {
                return ['ok' => false, 'result' => null, 'code' => 503, 'retry_after' => 0, 'failure' => 'network_failed',
                    'reference' => 'TG2-INIT-MP-API-235'];
            }
        });
        try {
            app(TelegramConnections::class)->configure('123:PrivateTestToken', true, ['proxy_host' => 'proxy.example']);
            $this->fail('Expected a network validation error.');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('proxy_host', $error->errors());
            $this->assertStringContainsString('TG2-INIT-MP-API-235', $error->errors()['proxy_host'][0]);
            $this->assertStringNotContainsString('PrivateTestToken', json_encode($error->errors()));
        }
    }

    public function test_telegram_worker_reports_missing_cli_extensions_before_loading_the_sdk(): void
    {
        $probe = new \Symfony\Component\Process\Process([PHP_BINARY, '-n', '-r',
            "require 'app/Modules/Notifications/Services/TelegramRuntimeRequirements.php'; echo json_encode(\\App\\Modules\\Notifications\\Services\\TelegramRuntimeRequirements::missingExtensions());"], base_path());
        $probe->mustRun();
        $missing = json_decode($probe->getOutput(), true, flags: JSON_THROW_ON_ERROR);
        $this->assertIsArray($missing);
        if ($missing === []) { return; } // Some PHP builds compile all required extensions in.

        $worker = new \Symfony\Component\Process\Process([PHP_BINARY, '-n', base_path('app/Modules/Notifications/Runtime/mtproto.php')], base_path());
        $worker->setInput('{}');
        $worker->mustRun();
        $result = json_decode($worker->getOutput(), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame('runtime_missing_extensions', $result['failure']);
        $this->assertSame($missing, $result['missing_extensions']);
        $this->assertSame('TG3-SET-PHP-0', $result['reference']);
    }

    public function test_only_settings_managers_can_delete_telegram_configuration_without_erasing_history(): void
    {
        $this->seed(\Database\Seeders\CorePermissionSeeder::class);
        $admin = User::factory()->create();
        $user = User::factory()->create();
        $role = \App\Core\Roles\Models\Role::query()->create(['name' => 'Settings operator', 'code' => 'telegram-delete-test', 'is_active' => true, 'is_system' => false]);
        $role->permissions()->attach(\App\Core\Permissions\Models\Permission::query()->where('code', 'settings.manage')->firstOrFail()->id, ['scope' => 'organization']);
        $admin->roles()->attach($role);
        $config = ['api_id' => 123, 'api_hash' => str_repeat('a', 32)];
        TelegramBot::create(['id' => 1, 'token' => '123:DeleteTest', 'username' => '', 'revision' => 1, 'enabled' => true, 'transport_config' => $config]);
        BaleBot::create(['id' => 1, 'token' => '123:OtherTest', 'username' => 'OtherBot', 'revision' => 1, 'enabled' => true]);
        $this->connect($user, 'telegram');
        $codeUser = User::factory()->create();
        app(TelegramConnections::class)->issueCode($codeUser);
        $linkId = DB::table('telegram_links')->value('id');
        foreach (['pending', 'sent'] as $status) {
            DB::table('telegram_deliveries')->insert(['user_id' => $user->id, 'link_id' => $linkId,
                'notification_id' => (string) \Illuminate\Support\Str::uuid(), 'status' => $status, 'available_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        }
        $this->actingAs($user)->delete(route('telegram.settings.destroy'))->assertForbidden();
        $this->assertDatabaseHas('telegram_bots', ['id' => 1]);
        $this->actingAs($admin)->get(route('telegram.settings.edit'))->assertInertia(
            fn (\Inertia\Testing\AssertableInertia $page) => $page->where('bot.has_token', true)->where('bot.username', '')->missing('bot.token')
        );

        $originalStorage = $this->app->storagePath();
        $temporary = sys_get_temp_dir().DIRECTORY_SEPARATOR.'oa-telegram-delete-'.bin2hex(random_bytes(12));
        $this->app->useStoragePath($temporary);
        try {
            $key = hash_hmac('sha256', '123:DeleteTest'.json_encode($config), (string) config('app.key'));
            $session = storage_path('app/private/telegram/'.$key);
            \Illuminate\Support\Facades\File::makeDirectory($session, 0700, true);
            file_put_contents($session.DIRECTORY_SEPARATOR.'test-session', 'synthetic');
            $this->actingAs($admin)->delete(route('telegram.settings.destroy'))->assertRedirect();
            $this->assertDirectoryDoesNotExist($session);
        } finally {
            $this->app->useStoragePath($originalStorage);
            if (is_dir($temporary)) { \Illuminate\Support\Facades\File::deleteDirectory($temporary); }
        }
        $this->assertDatabaseCount('telegram_bots', 0);
        $this->actingAs($admin)->get(route('telegram.settings.edit'))->assertInertia(
            fn (\Inertia\Testing\AssertableInertia $page) => $page->where('bot.has_token', false)
        );
        $this->assertDatabaseCount('telegram_links', 0);
        $this->assertDatabaseCount('telegram_pairing_codes', 0);
        $this->assertDatabaseHas('telegram_deliveries', ['status' => 'skipped', 'error_code' => 'bot_removed']);
        $this->assertDatabaseHas('telegram_deliveries', ['status' => 'sent']);
        $this->assertDatabaseHas('bale_bots', ['id' => 1]);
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
        $key = str_repeat("\xfb\xff", 8);
        foreach ([$key, "\xdd".$key, "\xee".$key.'example.org'] as $bytes) {
            $encoded = rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
            $this->assertSame(bin2hex($bytes), TelegramProxySecret::normalize($encoded));
            $payload['proxy_secret'] = $encoded;
            $this->put(route('telegram.settings.update'), $payload)->assertSessionHasNoErrors();
            $this->assertSame(bin2hex($bytes), TelegramBot::findOrFail(1)->transport_config['proxy_secret']);
        }
        $this->assertNull(TelegramProxySecret::normalize('not-a-valid-proxy-secret'));
        $payload['proxy_secret'] = 'bad';
        $this->put(route('telegram.settings.update'), $payload)->assertSessionHasErrors('proxy_secret');
        $this->actingAs(User::factory()->create())->get(route('telegram.settings.edit'))->assertForbidden();
    }

    public function test_telegram_bot_can_connect_over_https_without_mtproto_credentials(): void
    {
        $this->seed(\Database\Seeders\CorePermissionSeeder::class);
        $admin = User::factory()->create();
        $role = \App\Core\Roles\Models\Role::query()->create(['name' => 'Settings operator', 'code' => 'telegram-http-test', 'is_active' => true, 'is_system' => false]);
        $role->permissions()->attach(\App\Core\Permissions\Models\Permission::query()->where('code', 'settings.manage')->firstOrFail()->id, ['scope' => 'organization']);
        $admin->roles()->attach($role);
        Http::preventStrayRequests();
        Http::fake(function (HttpRequest $request) {
            return match (true) {
                str_ends_with($request->url(), '/getMe') => Http::response(['ok' => true, 'result' => ['username' => 'TestBot']]),
                str_ends_with($request->url(), '/getWebhookInfo') => Http::response(['ok' => true, 'result' => ['url' => '']]),
                default => Http::response(['ok' => true, 'result' => ['message_id' => 1]]),
            };
        });
        $this->actingAs($admin)->put(route('telegram.settings.update'), [
            'bot_token' => '123:TestToken', 'enabled' => true, 'use_proxy' => false,
        ])->assertSessionHasNoErrors()->assertRedirect();
        $bot = TelegramBot::query()->findOrFail(1);
        $this->assertFalse($bot->transport_config['use_proxy']);
        $this->assertTrue(app(TelegramApi::class)->request($bot->token, 'sendMessage', ['chat_id' => 123, 'text' => 'test'])['ok']);
        Http::assertSentCount(3);

        $bot->transport_config = ['use_proxy' => true, 'api_id' => 123, 'api_hash' => str_repeat('a', 32),
            'proxy_host' => 'proxy.example', 'proxy_port' => 443, 'proxy_secret' => str_repeat('b', 32)];
        $bot->update_offset = 9123;
        $bot->save();
        $this->put(route('telegram.settings.update'), ['enabled' => true, 'use_proxy' => false,
            'api_id' => 'invalid', 'proxy_secret' => 'invalid'])->assertSessionHasNoErrors();
        $config = $bot->fresh()->transport_config;
        $this->assertFalse($config['use_proxy']);
        $this->assertSame(str_repeat('b', 32), $config['proxy_secret']);
        $this->assertSame(0, $bot->fresh()->update_offset);
    }

    public function test_native_mozilla_uses_separate_proxy_auth_and_rotates_without_direct_fallback(): void
    {
        $vpn = app(\App\Modules\Notifications\Services\MozillaVpn::class);
        config(['services.mozilla_vpn' => ['client_id' => 'example', 'client_secret' => 'fixture',
            'redirect' => route('telegram.mozilla.callback')]]);
        $api = app(TelegramApi::class)->usingConfiguration(['proxy_type' => 'mozilla', 'use_proxy' => true]);
        Http::fake(function (HttpRequest $request, array $options) {
            if ($request->url() === 'https://oauth.accounts.firefox.com/v1/token') {
                if ($request['grant_type'] === 'refresh_token') {
                    $this->assertSame('refresh-one', $request['refresh_token']);
                }
                return Http::response(['access_token' => 'access', 'refresh_token' =>
                    $request['grant_type'] === 'refresh_token' ? 'refresh-two' : 'refresh-one']);
            }
            if ($request->url() === 'https://vpn.mozilla.org/api/v1/fpn/token') {
                $this->assertTrue($request->hasHeader('Authorization', 'Bearer access'));
                return Http::response(['token' => 'test-pass']);
            }
            $this->assertSame('https://api.telegram.org/bot123:fake/getMe', $request->url());
            $this->assertFalse($request->hasHeader('Proxy-Authorization'));
            $this->assertSame('https://p.m1.fastly-masque.net:2499', $options['proxy']);
            $this->assertSame(['Proxy-Authorization: Bearer test-pass'], $options['curl'][CURLOPT_PROXYHEADER]);
            return Http::response(['ok' => true, 'result' => ['username' => 'TestBot']]);
        });
        $this->assertSame('mozilla_failed', $api->request('123:fake', 'getMe')['failure']);
        Http::assertNothingSent();
        $this->seed(\Database\Seeders\CorePermissionSeeder::class);
        $admin = User::factory()->create();
        $role = \App\Core\Roles\Models\Role::query()->create(['name' => 'Settings', 'code' => 'vpn-admin', 'is_active' => true, 'is_system' => false]);
        $role->permissions()->attach(\App\Core\Permissions\Models\Permission::where('code', 'settings.manage')->firstOrFail()->id, ['scope' => 'organization']);
        $admin->roles()->attach($role);
        $this->actingAs(User::factory()->create())->post(route('telegram.mozilla.start'))->assertForbidden();
        $this->actingAs($admin)->post(route('telegram.mozilla.start'))->assertRedirect();
        $flow = session('mozilla_flow');
        $callback = route('telegram.mozilla.callback', ['code' => 'code', 'state' => $flow['state']]);
        $this->get($callback)->assertRedirect(route('telegram.settings.edit'));
        $this->get($callback)->assertForbidden();
        $this->assertTrue($vpn->linked());
        $this->assertTrue($api->request('123:fake', 'getMe')['ok']);
        $stored = \App\Core\Settings\Models\SystemSetting::where('key', 'notifications.mozilla_vpn.grant')->value('value');
        $this->assertSame('refresh-two', \Illuminate\Support\Facades\Crypt::decryptString($stored));
        $vpn->forget();
        $this->assertFalse($vpn->linked());
        $this->assertSame('mozilla_failed', $api->request('123:fake', 'getMe')['failure']);
        Http::assertSentCount(5);
    }

    public function test_firefox_socks_transport_is_loopback_only_and_fails_closed(): void
    {
        Http::fake(function (HttpRequest $request, array $options) {
            $this->assertSame('socks5h://127.0.0.1:1080', $options['proxy']);
            $this->assertSame('', $options['curl'][CURLOPT_NOPROXY]);
            return Http::response(['ok' => true, 'result' => ['username' => 'test_bot']]);
        });
        $config = ['use_proxy' => true, 'proxy_type' => 'firefox', 'local_port' => 1080];
        $api = app(TelegramApi::class);
        $this->assertTrue($api->usingConfiguration($config)->request('123:test', 'getMe')['ok']);
        $config['local_port'] = 0;
        $this->assertFalse($api->usingConfiguration($config)->request('123:test', 'getMe')['ok']);
        Http::assertSentCount(1);
    }

    public function test_proxy_test_requires_settings_permission_and_does_not_save_configuration(): void
    {
        $this->seed(\Database\Seeders\CorePermissionSeeder::class);
        $admin = User::factory()->create();
        $user = User::factory()->create();
        $role = \App\Core\Roles\Models\Role::query()->create(['name' => 'Settings operator', 'code' => 'telegram-proxy-test', 'is_active' => true, 'is_system' => false]);
        $role->permissions()->attach(\App\Core\Permissions\Models\Permission::query()->where('code', 'settings.manage')->firstOrFail()->id, ['scope' => 'organization']);
        $admin->roles()->attach($role);
        $api = new class extends TelegramApi {
            public array $seen = [];
            public function usingConfiguration(array $configuration): static { $this->seen = $configuration; return $this; }
            public function request(string $token, string $method, array $parameters = []): array {
                return ['ok' => true, 'result' => ['username' => 'TestBot'], 'code' => 200];
            }
        };
        $this->app->instance(TelegramApi::class, $api);
        $payload = ['bot_token' => '123:TestToken', 'use_proxy' => false, 'api_id' => 123,
            'api_hash' => str_repeat('a', 32), 'proxy_host' => 'proxy.example', 'proxy_port' => 443, 'proxy_secret' => str_repeat('b', 32)];
        $this->actingAs($user)->postJson(route('telegram.settings.test-proxy'), $payload)->assertForbidden();
        $this->actingAs($admin)->postJson(route('telegram.settings.test-proxy'), $payload)->assertOk()->assertJsonPath('ok', true);
        $this->assertTrue($api->seen['use_proxy']);
        $local = ['bot_token' => '123:TestToken', 'proxy_type' => 'firefox', 'local_port' => 1080];
        $this->postJson(route('telegram.settings.test-proxy'), $local)->assertOk()->assertJsonPath('ok', true);
        $this->assertSame('firefox', $api->seen['proxy_type']);
        $this->assertSame(1080, $api->seen['local_port']);
        $local['local_port'] = 80;
        $this->postJson(route('telegram.settings.test-proxy'), $local)->assertJsonValidationErrors('local_port');
        $this->assertDatabaseCount('telegram_bots', 0);
    }

    public function test_a_poll_from_the_previous_transport_cannot_restore_its_cursor(): void
    {
        TelegramBot::create(['id' => 1, 'token' => '123:TestToken', 'username' => 'TestBot',
            'revision' => 1, 'enabled' => true, 'transport_config' => ['use_proxy' => true], 'update_offset' => 42]);
        $this->app->instance(TelegramApi::class, new class extends TelegramApi {
            public function request(string $token, string $method, array $parameters = []): array {
                if ($method === 'getWebhookInfo') { return ['ok' => true, 'result' => ['url' => '']]; }
                $bot = TelegramBot::query()->findOrFail(1);
                $bot->transport_config = ['use_proxy' => false];
                $bot->update_offset = 0;
                $bot->save();
                return ['ok' => true, 'result' => [['update_id' => 43]]];
            }
        });
        app(TelegramDelivery::class)->poll();
        $this->assertSame(0, TelegramBot::query()->findOrFail(1)->update_offset);
    }
}
