<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Notifications;

use App\Models\User;
use App\Modules\Notifications\Models\BaleBot;
use App\Modules\Notifications\Models\BaleLink;
use App\Modules\Notifications\Notifications\ReminderNotification;
use App\Modules\Notifications\Services\BaleConnections;
use App\Modules\Notifications\Services\BaleDelivery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use App\Modules\Telephony\Models\CallRecord;
use App\Modules\Telephony\Models\ConfigurationRevision;
use Tests\TestCase;

class BaleNotificationTest extends TestCase
{
    use RefreshDatabase;

    private array $updates = [];
    private ?string $audioRequest = null;

    private function configureBot(): void
    {
        Http::preventStrayRequests();
        Http::fake(function ($request) {
            if (str_ends_with($request->url(), '/sendDocument')) {
                $this->audioRequest = $request->body();
            }
            return match (basename($request->url())) {
                'getMe' => Http::response(['ok' => true, 'result' => ['username' => 'OfficeTestBot']]),
                'getWebhookInfo' => Http::response(['ok' => true, 'result' => ['url' => '']]),
                'sendMessage' => Http::response(['ok' => true, 'result' => ['message_id' => 12]]),
                'sendDocument' => Http::response(['ok' => true, 'result' => ['message_id' => 13]]),
                'getUpdates' => Http::response(['ok' => true, 'result' => $this->updates]),
                default => Http::response(['ok' => true, 'result' => []]),
            };
        });
        app(BaleConnections::class)->configure('123:TestToken', true);
    }

    private function connect(User $user, string $chat = '123456'): BaleLink
    {
        $service = app(BaleConnections::class);
        $code = $service->issueCode($user);
        $service->acceptUpdate(['message' => ['text' => '/start '.$code,
            'from' => ['id' => $chat, 'is_bot' => false], 'chat' => ['id' => $chat, 'type' => 'private']]], 1);

        return BaleLink::query()->where('user_id', $user->id)->firstOrFail();
    }

    public function test_pairing_requires_private_chat_valid_code_and_explicit_preferences(): void
    {
        $this->configureBot();
        $user = User::factory()->create();
        $other = User::factory()->create();
        $service = app(BaleConnections::class);
        $code = $service->issueCode($user);
        $message = ['text' => '/start '.$code, 'from' => ['id' => 123456, 'is_bot' => false],
            'chat' => ['id' => 123456, 'type' => 'group']];
        $service->acceptUpdate(['message' => $message], 1);
        $this->assertDatabaseCount('bale_links', 0);
        $message['chat']['type'] = 'private';
        $service->acceptUpdate(['message' => $message], 1);
        $service->acceptUpdate(['message' => $message], 1);
        $this->assertDatabaseCount('bale_links', 1);
        $this->assertDatabaseCount('bale_pairing_codes', 0);
        $this->assertFalse($service->state($user)['calls']);
        $otherCode = $service->issueCode($other);
        $message['text'] = '/start '.$otherCode;
        $service->acceptUpdate(['message' => $message], 1);
        $this->assertDatabaseCount('bale_links', 1);
        $this->assertNotSame('123456', DB::table('bale_links')->value('chat_id'));
        $this->assertNotSame('123:TestToken', DB::table('bale_bots')->value('token'));
        $this->actingAs($user)->put(route('bale.settings.update'), ['enabled' => true])->assertForbidden();
        $this->get(route('bale.settings.edit'))->assertForbidden();
    }

    public function test_admin_configures_bot_in_settings_without_exposing_the_token(): void
    {
        $this->configureBot();
        $this->seed(\Database\Seeders\CorePermissionSeeder::class);
        $admin = User::factory()->create();
        $role = \App\Core\Roles\Models\Role::query()->create(['name' => 'Settings operator', 'code' => 'bale-settings-test', 'is_active' => true, 'is_system' => false]);
        $role->permissions()->attach(\App\Core\Permissions\Models\Permission::query()->where('code', 'settings.manage')->firstOrFail()->id, ['scope' => 'organization']);
        $admin->roles()->attach($role);
        $this->actingAs($admin)->put(route('bale.settings.update'), ['bot_token' => '456:NewToken', 'enabled' => true])->assertRedirect();
        $this->get(route('bale.settings.edit'))->assertOk()->assertInertia(fn ($page) => $page
            ->component('Core/Settings/Bale')->where('bot.username', 'OfficeTestBot')->missing('bot.token'));
        $this->assertNotSame('456:NewToken', DB::table('bale_bots')->value('token'));
    }

    public function test_notifications_are_opted_in_categorized_and_delivered_once(): void
    {
        $this->configureBot();
        $user = User::factory()->create();
        $this->connect($user);
        $service = app(BaleConnections::class);
        $service->preferences($user, ['notifications' => false, 'reminders' => true, 'calls' => false, 'previews' => false]);
        $user->notify(new ReminderNotification(['type' => 'task_reminder', 'title' => 'یادآوری', 'message' => 'خصوصی']));
        $user->notify(new ReminderNotification(['type' => 'chat_message', 'title' => 'پیام جدید', 'message' => 'متن']));
        $this->assertDatabaseCount('bale_deliveries', 1);
        app(BaleDelivery::class)->dispatch();
        app(BaleDelivery::class)->dispatch();
        $this->assertDatabaseHas('bale_deliveries', ['status' => 'sent']);
        Http::assertSentCount(3);
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/sendMessage')
            && $request['chat_id'] === '123456' && ! str_contains($request['text'], 'خصوصی'));
    }

    public function test_disconnect_or_bot_rotation_cancels_pending_delivery(): void
    {
        $this->configureBot();
        $user = User::factory()->create();
        $this->connect($user);
        $service = app(BaleConnections::class);
        $service->preferences($user, ['notifications' => true, 'reminders' => true, 'calls' => true, 'previews' => true]);
        $user->notify(new ReminderNotification(['type' => 'chat_message', 'title' => 'پیام']));
        $service->disconnect($user);
        app(BaleDelivery::class)->dispatch();
        $this->assertDatabaseHas('bale_deliveries', ['status' => 'skipped']);
        Http::assertSentCount(2);
    }

    public function test_poll_persists_offset_and_consumes_only_matching_private_updates(): void
    {
        $this->configureBot();
        $user = User::factory()->create();
        $code = app(BaleConnections::class)->issueCode($user);
        $this->updates = [['update_id' => 17, 'message' => [
                'text' => '/start '.$code, 'from' => ['id' => 790, 'is_bot' => false],
                'chat' => ['id' => 789, 'type' => 'private']]]];
        app(BaleDelivery::class)->poll();
        $this->assertTrue(app(BaleConnections::class)->state($user)['connected']);
        $this->assertSame(18, BaleBot::query()->findOrFail(1)->update_offset);
        app(BaleDelivery::class)->poll();
        $this->assertDatabaseCount('bale_links', 1);
    }

    public function test_expired_codes_and_unsafe_links_are_rejected(): void
    {
        $this->configureBot();
        $user = User::factory()->create();
        $code = app(BaleConnections::class)->issueCode($user);
        DB::table('bale_pairing_codes')->where('user_id', $user->id)->update(['expires_at' => now()->subMinute()]);
        app(BaleConnections::class)->acceptUpdate(['message' => ['text' => '/start '.$code,
            'from' => ['id' => 123, 'is_bot' => false], 'chat' => ['id' => 123, 'type' => 'private']]], 1);
        $this->assertDatabaseCount('bale_links', 0);
        config(['app.url' => 'http://office.test']);
        $delivery = app(BaleDelivery::class);
        foreach (['https://evil.test/path', '//evil.test', '/\\evil.test'] as $url) {
            $this->assertSame('عنوان', $delivery->format(['title' => 'عنوان', 'url' => $url], false));
        }
        $this->assertStringContainsString('http://office.test/tasks/1', $delivery->format(['title' => 'عنوان', 'url' => '/tasks/1'], false));
    }

    public function test_voice_attachment_requires_consent_and_current_mailbox_access(): void
    {
        $this->configureBot();
        Storage::fake('local');
        Storage::disk('local')->put('telephony/voicemail/test.wav', 'synthetic-audio');
        $user = User::factory()->create();
        $this->connect($user);
        app(BaleConnections::class)->preferences($user, ['notifications' => false, 'reminders' => false,
            'calls' => true, 'previews' => false, 'voice_files' => true]);
        $revision = ConfigurationRevision::query()->create(['revision' => str_repeat('a', 64), 'manifest' => []]);
        $record = CallRecord::query()->create(['external_id' => (string) Str::uuid(), 'configuration_revision_id' => $revision->id,
            'direction' => 'incoming', 'result' => 'voicemail', 'target_extension' => '1001', 'target_user_id' => $user->id,
            'started_at' => now()->subMinute(), 'ended_at' => now(), 'duration_seconds' => 60,
            'voicemail_path' => 'telephony/voicemail/test.wav', 'payload_hash' => str_repeat('b', 64)]);
        $user->notify(new ReminderNotification(['type' => 'telephony_voicemail', 'title' => 'پیام صوتی', 'record_id' => $record->id]));
        app(BaleDelivery::class)->dispatch();
        $this->assertDatabaseHas('bale_deliveries', ['status' => 'sent', 'audio_status' => 'sent']);
        $this->assertStringContainsString('synthetic-audio', $this->audioRequest);

        $user->notify(new ReminderNotification(['type' => 'telephony_voicemail', 'title' => 'پیام صوتی', 'record_id' => $record->id]));
        $record->update(['target_user_id' => User::factory()->create()->id]);
        app(BaleDelivery::class)->dispatch();
        $this->assertDatabaseHas('bale_deliveries', ['status' => 'skipped']);
        Http::assertSentCount(4);
    }
}
