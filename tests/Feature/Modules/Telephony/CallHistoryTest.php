<?php

namespace Tests\Feature\Modules\Telephony;

use App\Core\Departments\Models\Department;
use App\Core\Permissions\Models\Permission;
use App\Core\Roles\Models\Role;
use App\Models\User;
use App\Modules\Notifications\Notifications\TelephonyNotification;
use App\Modules\Telephony\Models\CallRecord;
use App\Modules\Telephony\Models\Device;
use App\Modules\Telephony\Models\Extension;
use App\Modules\Telephony\Models\UnitResponsibility;
use App\Modules\Telephony\Providers\TelephonyServiceProvider;
use App\Modules\Telephony\Services\PbxConfigurationArchive;
use Database\Seeders\CorePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CallHistoryTest extends TestCase
{
    use RefreshDatabase;

    private string $token;

    public function test_device_caller_directory_is_minimal_authenticated_and_omits_ambiguous_or_inactive_numbers(): void
    {
        $organizations = \App\Core\ExternalParties\Models\ExternalOrganization::query();
        $organizations->create(['name' => 'First', 'phone' => '02112345678', 'status' => 'active']);
        $organizations->create(['name' => 'Ambiguous', 'phone' => '+98 21 1234 5678', 'status' => 'active']);
        $organizations->create(['name' => 'Unique', 'phone' => '02122223333', 'status' => 'active']);
        $organizations->create(['name' => 'Inactive', 'phone' => '02199998888', 'status' => 'inactive']);
        $this->getJson(route('telephony.agent.caller-directory'))->assertUnauthorized();
        $response = $this->getJson(route('telephony.agent.caller-directory'), ['Authorization' => 'Bearer '.$this->token])
            ->assertOk()->assertJsonCount(1, 'entries')->assertJsonPath('entries.0.number', '+982122223333')->assertJsonPath('entries.0.name', 'Unique');
        $this->assertSame(['number', 'name'], array_keys($response->json('entries.0')));
        $this->assertNotNull($response->json('expires_at'));
        config(['telephony.enabled' => false]);
        $this->getJson(route('telephony.agent.caller-directory'), ['Authorization' => 'Bearer '.$this->token])->assertNotFound();
    }

    public function test_caller_display_uses_saved_template_and_preserves_minimal_agent_payload(): void
    {
        $organization = \App\Core\ExternalParties\Models\ExternalOrganization::query()->create(['name' => 'پالایشگاه', 'status' => 'active']);
        $department = \App\Core\ExternalParties\Models\ExternalDepartment::query()->create(['external_organization_id' => $organization->id, 'name' => 'مالی', 'status' => 'active']);
        \App\Core\ExternalParties\Models\ExternalContact::query()->create(['external_organization_id' => $organization->id, 'external_department_id' => $department->id, 'name' => 'صادقی', 'position' => 'کارشناس', 'phone' => '02122223333', 'status' => 'active']);
        $administrator = $this->administrator();
        $this->actingAs($administrator)->post(route('telephony.caller-display.save'), ['template' => '{name} {department} {organization}'])->assertSessionHas('success');
        $response = $this->getJson(route('telephony.agent.caller-directory'), ['Authorization' => 'Bearer '.$this->token])->assertOk()->assertJsonPath('entries.0.name', 'صادقی مالی پالایشگاه')->assertJsonPath('entries.0.number', '+982122223333');
        $this->assertSame(['number', 'name'], array_keys($response->json('entries.0')));
        $this->post(route('telephony.caller-display.save'), ['template' => '{name} {private_notes}'])->assertSessionHasErrors('template');
        $this->post(route('telephony.caller-display.save'), ['template' => "{name}\r\nInjected"])->assertSessionHasErrors('template');
        $this->post(route('telephony.caller-display.save'), ['template' => '{organization} — {name}'])->assertSessionHas('success');
        $this->getJson(route('telephony.agent.caller-directory'), ['Authorization' => 'Bearer '.$this->token])->assertOk()->assertJsonPath('entries.0.name', 'پالایشگاه — صادقی');
        $this->actingAs($this->user())->post(route('telephony.caller-display.save'), ['template' => '{name}'])->assertForbidden();
        $this->extension($administrator);
        $event = $this->data($this->revision(), ['caller_number' => '+982122223333']);
        $record = $this->completion($event)->assertOk()->json('record_id');
        $this->assertDatabaseHas('telephony_call_records', ['id' => $record, 'caller_name' => 'پالایشگاه — صادقی']);
        $this->assertSame('ثبت نشده', app(\App\Modules\Telephony\Services\CallerDisplayService::class)->forNumber('02199998888'));
        $this->assertNull(app(\App\Modules\Telephony\Services\CallerDisplayService::class)->forNumber(null));
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CorePermissionSeeder::class);
        config(['telephony.enabled' => true]);
        $this->app->register(TelephonyServiceProvider::class);
        $this->app['router']->getRoutes()->refreshNameLookups();
        Storage::fake('local');
        Notification::fake();
        $this->token = bin2hex(random_bytes(32));
        Device::query()->create(['name' => 'Test line', 'status' => 'linked', 'token_hash' => hash('sha256', $this->token)]);
    }

    public function test_extension_presence_is_authenticated_ephemeral_revocable_and_contains_no_call_details(): void
    {
        $owner = $this->user();
        $this->extension($owner);
        $revision = $this->revision();
        $device = Device::query()->firstOrFail();
        $device->update(['applied_revision' => $revision]);
        $headers = ['Authorization' => 'Bearer '.$this->token];
        $body = ['configuration_revision' => $revision, 'extensions' => [['number' => '1001', 'state' => 'ringing']]];
        $this->postJson(route('telephony.agent.presence'), $body)->assertUnauthorized();
        $this->postJson(route('telephony.agent.presence'), array_replace($body, ['configuration_revision' => str_repeat('f', 64)]), $headers)->assertUnprocessable();
        $this->postJson(route('telephony.agent.presence'), ['configuration_revision' => $revision, 'extensions' => [['number' => '9999', 'state' => 'available']]], $headers)->assertUnprocessable();
        $this->postJson(route('telephony.agent.presence'), ['configuration_revision' => $revision, 'extensions' => [['number' => '1001', 'state' => 'ringing', 'caller_number' => 'private']]], $headers)->assertUnprocessable();
        $this->postJson(route('telephony.agent.presence'), $body, $headers)->assertOk();
        $this->actingAs($this->user())->getJson(route('telephony.presence'))->assertForbidden();
        $response = $this->actingAs($owner)->getJson(route('telephony.presence'))->assertOk()->assertJsonPath('extensions.1001.state', 'ringing');
        $this->assertSame(['state', 'observed_at'], array_keys($response->json('extensions.1001')));
        $device->update(['status' => 'revoked']);
        $this->getJson(route('telephony.presence'))->assertOk()->assertJsonPath('extensions.1001.state', 'unknown');
        $device->update(['status' => 'linked']);
        $this->travel(26)->seconds();
        $this->getJson(route('telephony.presence'))->assertOk()->assertJsonPath('extensions.1001.state', 'unknown');
        $this->travelBack();
        config(['telephony.enabled' => false]);
        $this->getJson(route('telephony.presence'))->assertNotFound();
    }

    public function test_transfer_participants_keep_history_access_without_receiving_final_mailbox_access(): void
    {
        $initial = $this->user(); $final = $this->user(); $outsider = $this->user();
        $original = $this->extension($initial, '1001');
        $this->extension($final, '1002'); $this->extension($outsider, '1003');
        $data = $this->data($this->revision(), ['target_extension' => '1002', 'result' => 'voicemail', 'caller_selected_voicemail' => true, 'participant_extensions' => ['1001', '1002']]);
        $id = $this->completion($data, $this->wave())->assertOk()->json('record_id');
        $this->completion(array_replace($data, ['participant_extensions' => ['1002', '1001']]), $this->wave())->assertOk()->assertJsonPath('record_id', $id);
        $this->assertDatabaseCount('telephony_call_participants', 2);
        $this->actingAs($initial)->get(route('telephony.calls.index', ['search' => '1001']))->assertOk()->assertInertia(fn (Assert $page) => $page->where('records.total', 1)->where('records.data.0.audio_url', null)->has('records.data.0.participants', 2)->missing('records.data.0.participants.0.user_id'));
        $this->get(route('telephony.calls.voicemail', $id))->assertForbidden();
        $this->actingAs($final)->get(route('telephony.calls.voicemail', $id))->assertOk();
        $this->actingAs($outsider)->get(route('telephony.calls.index'))->assertOk()->assertInertia(fn (Assert $page) => $page->where('records.total', 0));
        $original->update(['user_id' => $outsider->id]);
        $this->actingAs($initial)->get(route('telephony.calls.index'))->assertOk()->assertInertia(fn (Assert $page) => $page->where('records.total', 1)->where('records.data.0.audio_url', null));
        $this->get(route('telephony.calls.voicemail', $id))->assertForbidden();
        $this->actingAs($outsider);
        $this->get(route('telephony.calls.index'))->assertOk()->assertInertia(fn (Assert $page) => $page->where('records.total', 0));
        $this->completion(array_replace($data, ['participant_extensions' => ['9999']]), $this->wave())->assertStatus(422);
        $this->completion(array_replace($data, ['participant_extensions' => ['1002']]), $this->wave())->assertStatus(409);
        $this->assertDatabaseCount('telephony_call_records', 1);
    }

    public function test_closed_hours_calls_have_a_distinct_result_and_notification(): void
    {
        $owner = $this->user();
        app(\App\Core\Settings\Services\SystemSettingsService::class)->set([
            \App\Modules\Telephony\Services\UnroutedCalls::KEY => json_encode(['owner' => $owner->id, 'recipients' => [$owner->id]]),
        ]);
        $this->extension($owner);
        $id = $this->completion($this->data($this->revision(), [
            'result' => 'closed', 'target_extension' => null, 'caller_number' => '989365209055',
        ]))->assertOk()->json('record_id');
        Notification::assertSentTo($owner, \App\Modules\Notifications\Notifications\MissedCallNotification::class,
            fn ($notification) => $notification->toArray($owner)['title'] === 'تماس خارج از ساعت کاری');
        $this->actingAs($owner)->get(route('telephony.calls.index', ['result' => 'closed']))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('stats.closed', 1)
                ->where('records.data.0.id', $id)->where('records.data.0.caller_display_number', '09365209055'));
        $this->assertDatabaseHas('telephony_call_records', ['id' => $id, 'caller_number' => '989365209055']);
        $this->completion($this->data($this->revision(), [
            'result' => 'closed', 'target_extension' => null, 'caller_number' => null, 'callback_number' => '09365209055',
        ]))->assertOk();
        Notification::assertSentTo($owner, \App\Modules\Notifications\Notifications\MissedCallNotification::class,
            fn ($notification) => str_contains($notification->toArray($owner)['message'], '09365209055'));
    }

    public function test_busy_and_unanswered_have_independent_counts_and_result_filters(): void
    {
        $this->extension($this->user());
        $revision = $this->revision();
        foreach (['missed', 'busy', 'abandoned', 'answered'] as $result) {
            $this->completion($this->data($revision, ['result' => $result, 'connected_seconds' => $result === 'answered' ? 10 : 0]))->assertOk();
        }
        $this->actingAs($this->administrator())->get(route('telephony.calls.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('stats.total', 4)->where('stats.missed', 1)->where('stats.busy', 1)->where('stats.abandoned', 1)->where('stats.answered', 1));
        foreach (['missed', 'busy'] as $result) {
            $this->get(route('telephony.calls.index', ['result' => $result]))->assertOk()->assertInertia(fn (Assert $page) => $page
                ->where('records.total', 1)->where('records.data.0.result', $result)->where('filters.result', $result));
        }
        $this->getJson(route('telephony.calls.index', ['result' => 'unknown-result']))->assertUnprocessable();
    }

    public function test_unrouted_follow_up_is_scoped_and_idempotent(): void
    {
        $owner = $this->user();
        $recipient = $this->user();
        $other = $this->user();
        $this->extension($other);
        $revision = $this->revision();
        $settings = ['owner' => $owner->id, 'recipients' => [$recipient->id]];
        $this->actingAs($other)->postJson(route('telephony.follow-up.save'), $settings)->assertForbidden();
        $this->actingAs($this->administrator())->post(route('telephony.follow-up.save'), $settings)->assertRedirect();
        $data = $this->data($revision, ['result' => 'abandoned', 'target_extension' => null, 'connected_seconds' => 0]);
        $this->completion($data)->assertOk();
        $this->completion($data)->assertOk();
        Notification::assertSentToTimes($recipient, \App\Modules\Notifications\Notifications\MissedCallNotification::class, 1);
        Notification::assertNotSentTo($owner, \App\Modules\Notifications\Notifications\MissedCallNotification::class);
        foreach ([$owner, $recipient] as $user) {
            $this->actingAs($user)->get(route('telephony.calls.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
                ->where('records.total', 1)->where('records.data.0.follow_up_name', $owner->name));
        }
        $this->actingAs($other)->get(route('telephony.calls.index'))->assertOk()->assertInertia(fn (Assert $page) => $page->where('records.total', 0));
    }

    public function test_callback_number_is_separate_and_idempotent(): void
    {
        $this->extension($this->user());
        $revision = $this->revision();
        $data = $this->data($revision, ['result' => 'abandoned', 'target_extension' => null,
            'caller_number' => null, 'callback_number' => '09123456789', 'connected_seconds' => 0]);
        $id = $this->completion($data)->assertOk()->json('record_id');
        $this->completion($data)->assertOk()->assertJsonPath('record_id', $id);
        $this->assertDatabaseHas('telephony_call_records', ['id' => $id, 'caller_number' => null,
            'callback_number' => '09123456789']);
        $this->completion(array_replace($data, ['callback_number' => '09123456780']))->assertConflict();
        $this->completion(array_replace($data, ['caller_number' => '02112345678']))->assertUnprocessable();
        $this->completion(array_replace($data, ['callback_number' => '123']))->assertUnprocessable();
    }

    private function user(): User
    {
        return User::factory()->create(['status' => 'active']);
    }

    private function administrator(): User
    {
        $user = $this->user();
        $role = Role::query()->create(['name' => 'Telephone admin', 'code' => 'phone-'.Str::random(12), 'is_active' => true, 'is_system' => false]);
        $role->permissions()->attach(Permission::query()->where('code', 'settings.manage')->firstOrFail()->id, ['scope' => 'organization']);
        $user->roles()->attach($role);

        return $user;
    }

    private function extension(User $owner, string $number = '1001'): Extension
    {
        return Extension::query()->create(['number' => $number, 'label' => 'Personal '.$number, 'owner_type' => 'user', 'user_id' => $owner->id, 'is_active' => true]);
    }

    private function revision(): string
    {
        return app(PbxConfigurationArchive::class)->snapshot()['revision'];
    }

    private function data(string $revision, array $changes = []): array
    {
        return array_replace([
            'external_id' => (string) Str::uuid(), 'configuration_revision' => $revision,
            'direction' => 'incoming', 'result' => 'answered', 'target_extension' => '1001',
            'caller_number' => '+982112345678', 'connected_seconds' => 10,
            'started_at' => now()->subMinute()->toISOString(), 'ended_at' => now()->subSeconds(30)->toISOString(),
        ], $changes);
    }

    private function wave(int $seconds = 3): UploadedFile
    {
        $bytes = $seconds * 16000;

        return UploadedFile::fake()->createWithContent('message.wav', 'RIFF'.pack('V', $bytes + 36).'WAVEfmt '.pack('VvvVVvv', 16, 1, 1, 8000, 16000, 2, 16).'data'.pack('V', $bytes).str_repeat("\0", $bytes));
    }

    private function completion(array $data, ?UploadedFile $audio = null, ?string $token = null)
    {
        return $this->post(route('telephony.agent.completions'), $data + ($audio ? ['audio' => $audio] : []), ['Accept' => 'application/json', 'Authorization' => 'Bearer '.($token ?? $this->token)]);
    }

    public function test_incomplete_incoming_calls_remain_visible_to_administrator_without_message_audio(): void
    {
        $this->extension($this->user());
        $revision = $this->revision();
        $ids = [];
        foreach ([['abandoned', null], ['missed', '1001'], ['abandoned', '1001'], ['failed', '1001']] as [$result, $target]) {
            $data = $this->data($revision, ['result' => $result, 'target_extension' => $target, 'connected_seconds' => 0]);
            $id = $this->completion($data)->assertOk()->assertJsonPath('delivered', true)->json('record_id');
            $this->completion($data)->assertOk()->assertJsonPath('record_id', $id);
            $ids[] = $id;
        }
        sort($ids);
        $this->actingAs($this->administrator())->get(route('telephony.calls.index'))
            ->assertOk()->assertInertia(fn (Assert $page) => $page->where('records.total', 4)
                ->where('records.data', fn ($records) => collect($records)->pluck('id')->sort()->values()->all() === $ids)
                ->where('stats.total', 4));
        $this->get(route('telephony.calls.index', ['mailbox' => 1]))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('records.total', 0));
        $this->assertSame([], Storage::disk('local')->allFiles('telephony/voicemail'));
    }

    public function test_only_unanswered_calls_notify_the_target_and_replays_do_not_notify_again(): void
    {
        $owner = $this->user();
        $other = $this->user();
        $this->extension($owner);
        $revision = $this->revision();
        foreach (['busy', 'abandoned', 'missed'] as $result) {
            $data = $this->data($revision, ['result' => $result, 'connected_seconds' => 0]);
            $this->completion($data)->assertOk();
            $this->completion($data)->assertOk();
        }
        Notification::assertSentToTimes($owner, \App\Modules\Notifications\Notifications\MissedCallNotification::class, 1);
        Notification::assertNotSentTo($other, \App\Modules\Notifications\Notifications\MissedCallNotification::class);
    }

    public function test_history_uses_telephone_timezone_and_local_date_boundaries_with_utc_storage(): void
    {
        config(['app.timezone' => 'UTC', 'telephony.timezone' => 'Asia/Tehran']);
        $previousZone = date_default_timezone_get();
        date_default_timezone_set('UTC');
        try {
            $this->travelTo(\Carbon\CarbonImmutable::parse('2026-12-05T14:00:00+03:30'));
            $this->extension($this->user());
            $revision = $this->revision();
            $ids = [];
            foreach (['2026-12-03T20:29:59Z', '2026-12-03T20:30:00Z', '2026-12-04T20:29:59Z', '2026-12-04T20:30:00Z'] as $index => $start) {
                $data = $this->data($revision, ['started_at' => $start, 'ended_at' => \Carbon\CarbonImmutable::parse($start)->addSeconds(5)->toISOString(), 'connected_seconds' => 0]);
                $id = $this->completion($data)->assertOk()->json('record_id');
                if (in_array($index, [1, 2], true)) {
                    $ids[] = $id;
                }
            }
            sort($ids);
            $this->actingAs($this->administrator())->get(route('telephony.calls.index', ['from' => '2026-12-04', 'to' => '2026-12-04']))
                ->assertOk()->assertInertia(fn (Assert $page) => $page->where('timeZone', 'Asia/Tehran')->where('records.total', 2)
                    ->where('records.data', fn ($records) => collect($records)->pluck('id')->sort()->values()->all() === $ids)
                    ->where('records.data.0.started_at', '2026-12-04T20:29:59+00:00'));
        } finally {
            date_default_timezone_set($previousZone);
            $this->travelBack();
        }
    }

    public function test_device_authentication_and_approved_configuration_are_required(): void
    {
        $owner = $this->user();
        $this->extension($owner);
        $data = $this->data($this->revision());
        $this->completion($data, token: '')->assertUnauthorized();
        $this->completion(array_replace($data, ['configuration_revision' => str_repeat('f', 64)]))->assertUnprocessable()->assertJsonValidationErrors('configuration_revision');
        Device::query()->firstOrFail()->update(['status' => 'revoked']);
        $this->completion($data)->assertUnauthorized();
        $this->assertDatabaseCount('telephony_call_records', 0);
    }

    public function test_voicemail_requires_caller_choice_and_cannot_be_general_call_recording(): void
    {
        $this->extension($this->user());
        $data = $this->data($this->revision());
        $this->completion($data, $this->wave())->assertUnprocessable()->assertJsonValidationErrors('audio');
        $data['result'] = 'voicemail';
        $this->completion($data, $this->wave())->assertUnprocessable()->assertJsonValidationErrors('caller_selected_voicemail');
        $data['caller_selected_voicemail'] = false;
        $this->completion($data, $this->wave())->assertUnprocessable()->assertJsonValidationErrors('audio');
        $data['caller_selected_voicemail'] = true;
        $this->completion($data, $this->wave(1))->assertUnprocessable()->assertJsonValidationErrors('audio');
        $this->completion($data, UploadedFile::fake()->createWithContent('message.wav', 'not audio'))->assertUnprocessable();
        $this->assertDatabaseCount('telephony_call_records', 0);
        $this->assertSame([], Storage::disk('local')->allFiles('telephony/voicemail'));
    }

    public function test_multipart_voicemail_uses_numeric_boolean_form_fields(): void
    {
        $this->extension($this->user());
        $data = $this->data($this->revision(), ['result' => 'voicemail', 'caller_selected_voicemail' => 'true']);
        $this->completion($data, $this->wave())->assertUnprocessable()->assertJsonValidationErrors('caller_selected_voicemail');
        $data['caller_selected_voicemail'] = '1';
        $this->completion($data, $this->wave())->assertOk()->assertJsonPath('delivered', true);
        $data['caller_selected_voicemail'] = '0';
        $this->completion($data, $this->wave())->assertUnprocessable()->assertJsonValidationErrors('audio');
        $this->assertDatabaseCount('telephony_call_records', 1);
    }

    public function test_retry_is_idempotent_and_conflicts_do_not_overwrite_content_or_notify_again(): void
    {
        $owner = $this->user();
        $this->extension($owner);
        $data = $this->data($this->revision(), ['result' => 'voicemail', 'caller_selected_voicemail' => true]);
        $first = $this->completion($data, $this->wave())->assertOk()->json('record_id');
        $this->completion($data, $this->wave())->assertOk()->assertJsonPath('record_id', $first);
        $this->completion(array_replace($data, ['caller_number' => '+982198765432']), $this->wave())->assertStatus(409);
        $this->assertDatabaseCount('telephony_call_records', 1);
        $this->assertCount(1, Storage::disk('local')->allFiles('telephony/voicemail'));
        Notification::assertSentTo($owner, TelephonyNotification::class);
        Notification::assertCount(1);
        $this->actingAs($owner)->get(route('telephony.calls.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Telephony/Calls')->where('records.total', 1)->where('canManage', false)
            ->where('records.data.0.caller_number', '+982112345678')->where('records.data.0.caller_display_number', '02112345678')
            ->where('records.data.0.audio_url', route('telephony.calls.voicemail', $first))
            ->missing('records.data.0.voicemail_path')->missing('records.data.0.payload_hash'));
        $this->get(route('telephony.calls.voicemail', $first))->assertOk()->assertHeader('Content-Type', 'audio/wav');
    }

    public function test_number_reassignment_does_not_transfer_old_history_or_voicemail(): void
    {
        $old = $this->user();
        $new = $this->user();
        $extension = $this->extension($old);
        $revision = $this->revision();
        $extension->update(['user_id' => $new->id]);
        $this->assertNotSame($revision, $this->revision());
        $data = $this->data($revision, ['result' => 'voicemail', 'caller_selected_voicemail' => true, 'target_user_id' => $new->id]);
        $id = $this->completion($data, $this->wave())->assertOk()->json('record_id');
        $this->assertDatabaseHas('telephony_call_records', ['id' => $id, 'target_user_id' => $old->id]);
        $this->actingAs($old)->get(route('telephony.calls.index'))->assertOk()->assertInertia(fn (Assert $page) => $page->where('records.total', 1));
        $this->actingAs($new)->get(route('telephony.calls.index'))->assertOk()->assertInertia(fn (Assert $page) => $page->where('records.total', 0));
        $this->get(route('telephony.calls.voicemail', $id))->assertForbidden();
        $this->actingAs($old)->get(route('telephony.calls.voicemail', $id))->assertOk();
    }

    public function test_call_participant_cannot_listen_to_another_persons_mailbox(): void
    {
        $owner = $this->user();
        $caller = $this->user();
        $this->extension($owner);
        $this->extension($caller, '1002');
        $data = $this->data($this->revision(), ['direction' => 'internal', 'source_extension' => '1002', 'caller_number' => null, 'result' => 'voicemail', 'caller_selected_voicemail' => true]);
        $id = $this->completion($data, $this->wave())->assertOk()->json('record_id');
        $this->actingAs($caller)->get(route('telephony.calls.index'))->assertOk()->assertInertia(fn (Assert $page) => $page->where('records.total', 1)->where('records.data.0.audio_url', null));
        $this->get(route('telephony.calls.voicemail', $id))->assertForbidden();
        $this->actingAs($owner)->get(route('telephony.calls.voicemail', $id))->assertOk();
        $this->actingAs($this->administrator())->get(route('telephony.calls.voicemail', $id))->assertOk();
    }

    public function test_department_mailbox_is_limited_to_manager_and_explicit_active_responsible(): void
    {
        $manager = $this->user();
        $responsible = $this->user();
        $ordinary = $this->user();
        $unit = Department::query()->create(['name' => 'Unit A', 'manager_id' => $manager->id, 'is_active' => true]);
        $unit->members()->attach([$responsible->id, $ordinary->id], ['is_primary' => true, 'joined_at' => now()]);
        UnitResponsibility::query()->create(['department_id' => $unit->id, 'user_id' => $responsible->id, 'assigned_by' => $manager->id]);
        Extension::query()->create(['number' => '1001', 'label' => 'Unit A', 'owner_type' => 'department', 'department_id' => $unit->id, 'is_active' => true]);
        $this->extension($ordinary, '1002');
        $revision = $this->revision();
        $id = $this->completion($this->data($revision, ['result' => 'voicemail', 'caller_selected_voicemail' => true]), $this->wave())->assertOk()->json('record_id');
        foreach ([$manager, $responsible] as $actor) {
            $this->actingAs($actor)->get(route('telephony.calls.voicemail', $id))->assertOk();
            Notification::assertSentTo($actor, TelephonyNotification::class);
        }
        Notification::assertNotSentTo($ordinary, TelephonyNotification::class);
        $this->actingAs($ordinary)->get(route('telephony.calls.index'))->assertOk()->assertInertia(fn (Assert $page) => $page->where('records.total', 0));
        $this->get(route('telephony.calls.voicemail', $id))->assertForbidden();
        $personal = $this->completion($this->data($revision, ['target_extension' => '1002', 'result' => 'voicemail', 'caller_selected_voicemail' => true]), $this->wave())->assertOk()->json('record_id');
        $this->actingAs($manager)->get(route('telephony.calls.voicemail', $personal))->assertForbidden();
        $unit->members()->detach($responsible->id);
        $this->actingAs($responsible)->get(route('telephony.calls.voicemail', $id))->assertForbidden();
        $unit->update(['is_active' => false]);
        $this->actingAs($manager)->get(route('telephony.calls.voicemail', $id))->assertForbidden();
    }

    public function test_managers_assign_only_active_members_of_their_own_department(): void
    {
        $manager = $this->user();
        $member = $this->user();
        $outsider = $this->user();
        $unit = Department::query()->create(['name' => 'Managed unit', 'manager_id' => $manager->id, 'is_active' => true]);
        $unit->members()->attach($member->id, ['is_primary' => true, 'joined_at' => now()]);
        $other = Department::query()->create(['name' => 'Other unit', 'manager_id' => $outsider->id, 'is_active' => true]);
        $this->actingAs($manager)->get(route('telephony.unit-settings'))->assertOk()->assertInertia(fn (Assert $page) => $page->component('Telephony/UnitSettings')->has('departments', 1));
        $this->put(route('telephony.unit-settings.update', $unit->id), ['user_id' => $outsider->id])->assertSessionHasErrors('user_id');
        $this->put(route('telephony.unit-settings.update', $other->id), ['user_id' => $member->id])->assertForbidden();
        $this->put(route('telephony.unit-settings.update', $unit->id), ['user_id' => $member->id])->assertSessionHas('success');
        $this->assertDatabaseHas('telephony_unit_responsibilities', ['department_id' => $unit->id, 'user_id' => $member->id]);
        $this->actingAs($member)->put(route('telephony.unit-settings.update', $unit->id), ['user_id' => null])->assertForbidden();
        $this->actingAs($manager)->put(route('telephony.unit-settings.update', $unit->id), ['user_id' => null])->assertSessionHas('success');
        $this->assertDatabaseCount('telephony_unit_responsibilities', 0);
        $member->update(['status' => 'inactive']);
        $this->put(route('telephony.unit-settings.update', $unit->id), ['user_id' => $member->id])->assertSessionHasErrors('user_id');
    }

    public function test_outgoing_reports_require_historical_permission_and_do_not_claim_human_answer(): void
    {
        $extension = $this->extension($this->user());
        $data = $this->data($this->revision(), ['direction' => 'outgoing', 'result' => 'dialed', 'source_extension' => '1001', 'target_extension' => null, 'caller_number' => null, 'dialed_number' => '02112345678']);
        $this->completion($data)->assertUnprocessable()->assertJsonValidationErrors('source_extension');
        $extension->update(['allow_outbound' => true]);
        app(\App\Core\Settings\Services\SystemSettingsService::class)->set(['telephony.outgoing' => json_encode(['enabled' => true, 'prefix' => '9'])]);
        $data['configuration_revision'] = $this->revision();
        $this->completion(array_replace($data, ['result' => 'answered']))->assertUnprocessable()->assertJsonValidationErrors('result');
        $this->completion($data)->assertOk();
        $this->assertDatabaseHas('telephony_call_records', ['result' => 'dialed', 'dialed_number' => '02112345678']);
    }

    public function test_directory_preserves_existing_external_party_permissions(): void
    {
        $owner = $this->user();
        $this->extension($owner);
        $organization = \App\Core\ExternalParties\Models\ExternalOrganization::query()->create(['name' => 'شرکت نمونه', 'phone' => '02112345678', 'status' => 'active']);
        $this->actingAs($owner)->get(route('telephony.directory'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Telephony/Directory')->where('canViewExternal', false)->has('extensions', 1)->has('contacts', 0));
        $this->get(route('telephony.directory', ['search' => '۱۰۰۱']))->assertOk()->assertInertia(fn (Assert $page) => $page->has('extensions', 1));
        $role = Role::query()->create(['name' => 'Directory reader', 'code' => 'directory-reader', 'is_active' => true]);
        $role->permissions()->attach(Permission::query()->where('code', 'external_parties.view')->firstOrFail()->id, ['scope' => 'organization']);
        $owner->roles()->attach($role);
        $this->actingAs($owner->fresh())->get(route('telephony.directory', ['search' => '+982112345678']))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('canViewExternal', true)->has('contacts', 1)->where('contacts.0.name', $organization->name)->missing('contacts.0.address')->missing('contacts.0.email'));
        $organization->update(['status' => 'inactive']);
        $this->get(route('telephony.directory'))->assertOk()->assertInertia(fn (Assert $page) => $page->has('contacts', 0));
    }

    public function test_caller_identity_requires_a_unique_normalized_active_number(): void
    {
        $directory = app(\App\Core\ExternalParties\Services\PhoneIdentityService::class);
        $this->assertSame('+982112345678', $directory->normalize('۰۲۱ (۱۲۳۴) ۵۶۷۸'));
        $this->assertSame('+982112345678', $directory->normalize('0098 21 1234 5678'));
        foreach (['09350001234', '989350001234', '+989350001234', '00989350001234', '۰۹۳۵۰۰۰۱۲۳۴'] as $variant) {
            $this->assertSame('+989350001234', $directory->normalize($variant));
        }
        foreach (['989350001234', '+989350001234', '00989350001234'] as $variant) {
            $this->assertSame('09350001234', $directory->displayNumber($variant));
        }
        foreach (['09350001234', '+442012345678', '98123', '980123456789', 'anonymous'] as $unchanged) {
            $this->assertSame($unchanged, $directory->displayNumber($unchanged));
        }
        $this->assertNull($directory->displayNumber(null));
        $this->assertNull($directory->normalize('private'));
        $this->assertNull($directory->normalize('02112345678 / 02187654321'));
        $organization = \App\Core\ExternalParties\Models\ExternalOrganization::query()->create(['name' => 'شرکت پاسخگو', 'phone' => '02112345678', 'status' => 'active']);
        $this->extension($this->user());
        $data = $this->data($this->revision());
        $id = $this->completion($data)->assertOk()->json('record_id');
        $this->assertDatabaseHas('telephony_call_records', ['id' => $id, 'caller_name' => 'شرکت پاسخگو']);
        $organization->update(['name' => 'نام جدید']);
        $this->completion($data)->assertOk()->assertJsonPath('record_id', $id);
        $this->assertDatabaseHas('telephony_call_records', ['id' => $id, 'caller_name' => 'شرکت پاسخگو']);
        \App\Core\ExternalParties\Models\ExternalOrganization::query()->create(['name' => 'Duplicate', 'phone' => '+98 21 1234 5678', 'status' => 'active']);
        $this->assertNull($directory->findUnique('02112345678'));
        $organization->update(['status' => 'inactive']);
        $this->assertSame('Duplicate', $directory->findUnique('02112345678')['name']);
        $this->assertNull($directory->findUnique(null));
        $mobile = \App\Core\ExternalParties\Models\ExternalContact::query()->create(['external_organization_id' => $organization->id, 'name' => 'Mobile example', 'mobile' => '09350001234', 'status' => 'active']);
        $organization->update(['status' => 'active']);
        $this->assertSame($mobile->id, $directory->findUnique('989350001234')['id']);
    }

    public function test_inactive_users_and_disabled_module_cannot_read_or_upload(): void
    {
        $owner = $this->user();
        $this->extension($owner);
        $data = $this->data($this->revision(), ['result' => 'voicemail', 'caller_selected_voicemail' => true]);
        $id = $this->completion($data, $this->wave())->assertOk()->json('record_id');
        $owner->update(['status' => 'inactive']);
        $this->actingAs($owner)->get(route('telephony.calls.voicemail', $id))->assertForbidden();
        $owner->update(['status' => 'active']);
        config(['telephony.enabled' => false]);
        $this->completion($data, $this->wave())->assertNotFound();
        $this->get(route('telephony.calls.voicemail', $id))->assertNotFound();
        $this->get(route('telephony.calls.index'))->assertNotFound();
    }
}
