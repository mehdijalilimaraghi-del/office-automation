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
