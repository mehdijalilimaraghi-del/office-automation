<?php

namespace Tests\Feature\Modules\Telephony;

use App\Core\Permissions\Models\Permission;
use App\Core\Roles\Models\Role;
use App\Models\User;
use App\Modules\Telephony\Models\Device;
use App\Modules\Telephony\Models\Extension;
use App\Modules\Telephony\Providers\TelephonyServiceProvider;
use App\Modules\Telephony\Services\PbxConfigurationService;
use Database\Seeders\CorePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CallFlowTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    public function test_optional_audio_can_be_removed_without_affecting_other_roles(): void
    {
        foreach (['waiting', 'busy'] as $role) {
            $this->actingAs($this->admin)->post(route('telephony.scenarios.audio.save', $role), ['audio' => $this->wave()])->assertSessionHas('success');
        }
        $this->delete(route('telephony.scenarios.audio.remove', 'waiting'))->assertSessionHas('success');
        $audio = app(\App\Modules\Telephony\Services\CallFlowService::class)->audio();
        $this->assertArrayNotHasKey('waiting', $audio);
        $this->assertArrayHasKey('busy', $audio);
        $this->assertArrayNotHasKey('waiting', app(PbxConfigurationService::class)->manifest()['call_flow']['audio']);
        $this->get(route('telephony.scenarios.audio', 'waiting'))->assertNotFound();
        $this->delete(route('telephony.scenarios.audio.remove', 'unknown'))->assertNotFound();
        $this->actingAs(User::factory()->create(['status' => 'active']))->delete(route('telephony.scenarios.audio.remove', 'busy'))->assertForbidden();
    }

    public function test_active_voicemail_required_prompt_cannot_be_removed(): void
    {
        $service = app(\App\Core\Settings\Services\SystemSettingsService::class);
        $service->set(['telephony.call_flow' => json_encode(['unavailable_action' => 'voicemail'])]);
        $this->actingAs($this->admin)->post(route('telephony.scenarios.audio.save', 'recording'), ['audio' => $this->wave()])->assertSessionHas('success');
        $this->delete(route('telephony.scenarios.audio.remove', 'recording'))->assertSessionHasErrors('audio');
        $this->assertArrayHasKey('recording', app(\App\Modules\Telephony\Services\CallFlowService::class)->audio());
    }

    public function test_failed_upload_has_a_localized_message(): void
    {
        $file = new UploadedFile(__FILE__, 'prompt.wav', 'audio/wav', UPLOAD_ERR_INI_SIZE, true);
        $this->actingAs($this->admin)->post(route('telephony.scenarios.audio.save', 'waiting'), ['audio' => $file])->assertSessionHasErrors('audio');
        $this->assertStringContainsString('سقف', session('errors')->get('audio')[0]);
    }

    public function test_closed_hours_prompt_cannot_be_removed_while_schedule_is_active(): void
    {
        app(\App\Core\Settings\Services\SystemSettingsService::class)->set(['telephony.call_flow' => json_encode(['business_enabled' => true])]);
        $this->actingAs($this->admin)->post(route('telephony.scenarios.audio.save', 'closed'), ['audio' => $this->wave()])->assertSessionHas('success');
        $this->delete(route('telephony.scenarios.audio.remove', 'closed'))->assertSessionHasErrors('audio');
        $this->assertArrayHasKey('closed', app(\App\Modules\Telephony\Services\CallFlowService::class)->audio());
    }

    public function test_malformed_audio_array_is_validation_error_not_type_error(): void
    {
        $this->actingAs($this->admin)->post(route('telephony.scenarios.audio.save', 'waiting'), ['audio' => [$this->wave()]])->assertSessionHasErrors('audio');
    }

    public function test_fax_instruction_requires_protocol_three_and_is_private(): void
    {
        $this->actingAs($this->admin)->post(route('telephony.scenarios.audio.save', 'fax_ready'), ['audio' => $this->wave()])->assertSessionHas('success');
        $configuration = app(PbxConfigurationService::class);
        $this->assertSame(3, $configuration->requiredAgentProtocol());
        $this->assertSame('fax_ready.wav', $configuration->manifest()['call_flow']['audio']['fax_ready']['file']);
        $token = bin2hex(random_bytes(32));
        Device::query()->create(['name' => 'Fax PBX', 'status' => 'linked', 'token_hash' => hash('sha256', $token), 'agent_protocol' => 2]);
        $headers = ['Authorization' => 'Bearer '.$token];
        $this->get(route('telephony.agent.configuration'), $headers)->assertStatus(409)->assertJsonPath('error', 'configuration_agent_upgrade_required');
        $this->post(route('telephony.agent.heartbeat'), ['runtime_state' => 'stopped', 'agent_protocol' => 3], $headers)->assertOk();
        $this->get(route('telephony.agent.configuration'), $headers)->assertOk();
        $this->get(route('telephony.agent.prompts', 'fax_ready'), $headers)->assertOk()->assertHeader('Content-Type', 'audio/wav');
        $this->get(route('telephony.agent.prompts', 'fax_ready'))->assertUnauthorized();
        $this->actingAs(User::factory()->create(['status' => 'active']))->post(route('telephony.scenarios.audio.save', 'fax_ready'), ['audio' => $this->wave()])->assertForbidden();
    }

    public function test_department_ring_groups_preserve_order_and_protect_their_members(): void
    {
        $department = \App\Core\Departments\Models\Department::query()->create(['name' => 'Support', 'is_active' => true]);
        Extension::query()->create(['number' => '1002', 'label' => 'Second person', 'owner_type' => 'user', 'user_id' => User::factory()->create(['status' => 'active'])->id, 'is_active' => true]);
        $data = ['number' => '3000', 'label' => 'Support group', 'owner_type' => 'department', 'department_id' => $department->id,
            'user_id' => null, 'is_active' => true, 'allow_outbound' => false, 'ring_strategy' => 'sequential', 'ring_members' => ['1002', '1001']];
        $this->actingAs($this->admin)->post(route('telephony.extensions.store'), $data)->assertSessionHas('success');
        $group = Extension::query()->where('number', '3000')->firstOrFail();
        $this->assertSame(['1002', '1001'], $group->ring_members);
        $manifest = app(PbxConfigurationService::class)->manifest();
        $exported = collect($manifest['extensions'])->firstWhere('number', '3000');
        $this->assertSame('sequential', $exported['ring_strategy']);
        $this->assertSame($department->id, $exported['department_id']);
        $this->assertSame(2, app(PbxConfigurationService::class)->requiredAgentProtocol());
        $this->post(route('telephony.extensions.store'), [...$data, 'number' => '3001', 'ring_members' => ['3000']])->assertSessionHasErrors('ring_members.0');
        $this->put(route('telephony.extensions.update', $group), [...$data, 'ring_strategy' => 'queue', 'queue_wait_seconds' => 0])->assertSessionHasErrors('queue_wait_seconds');
        $this->put(route('telephony.extensions.update', $group), [...$data, 'ring_strategy' => 'queue', 'queue_wait_seconds' => 35])->assertSessionHas('success');
        $this->assertSame(35, $group->fresh()->queue_wait_seconds);
        $member = Extension::query()->where('number', '1001')->firstOrFail();
        $this->put(route('telephony.extensions.update', $member), [
            'number' => '1001', 'label' => 'First person', 'owner_type' => 'user', 'user_id' => $this->admin->id,
            'department_id' => null, 'is_active' => false, 'allow_outbound' => false,
        ])->assertSessionHasErrors('is_active');
        $this->put(route('telephony.extensions.update', $group), [...$data, 'ring_strategy' => 'single'])->assertSessionHas('success');
        $this->assertSame([], $group->fresh()->ring_members);
    }

    public function test_business_hours_require_days_a_real_prompt_and_an_active_after_hours_destination(): void
    {
        config(['app.timezone' => 'UTC', 'telephony.timezone' => 'Asia/Tehran']);
        $data = app(\App\Modules\Telephony\Services\CallFlowService::class)->settings();
        $data = [...$data, 'business_enabled' => true, 'closed_action' => 'operator', 'closed_number' => '1001'];
        $this->actingAs($this->admin)->post(route('telephony.scenarios.save'), $data)->assertSessionHasErrors(['business_enabled' => 'فایل صوتی «خارج از ساعت کاری» هنوز ذخیره نشده است. در تب «فایل‌های صوتی»، آن را بارگذاری و ذخیره کنید؛ سپس زمان‌بندی را ذخیره کنید.']);
        $this->post(route('telephony.scenarios.audio.save', 'closed'), ['audio' => $this->wave()])->assertSessionHas('success');
        $this->post(route('telephony.scenarios.save'), [...$data, 'business_days' => []])->assertSessionHasErrors(['business_days' => 'حداقل یک روز پاسخ‌گویی را انتخاب کنید.']);
        $this->post(route('telephony.scenarios.save'), [...$data, 'business_end' => $data['business_start']])->assertSessionHasErrors(['business_end' => 'ساعت پایان پاسخ‌گویی باید با ساعت شروع متفاوت باشد.']);
        $this->post(route('telephony.scenarios.save'), [...$data, 'closed_number' => '9999'])->assertSessionHasErrors('closed_number');
        $this->post(route('telephony.scenarios.save'), $data)->assertSessionHas('success');
        $manifest = app(PbxConfigurationService::class)->manifest();
        $this->assertTrue($manifest['call_flow']['business_enabled']);
        $this->assertSame('Asia/Tehran', $manifest['call_flow']['business_timezone']);
        $this->assertSame('closed.wav', $manifest['call_flow']['audio']['closed']['file']);
        $this->assertSame(2, app(PbxConfigurationService::class)->requiredAgentProtocol());
        $extension = Extension::query()->where('number', '1001')->firstOrFail();
        $this->put(route('telephony.extensions.update', $extension), [
            'number' => '1001', 'label' => 'Operator', 'owner_type' => 'user', 'user_id' => $this->admin->id,
            'department_id' => null, 'is_active' => false, 'allow_outbound' => false,
        ])->assertSessionHasErrors('is_active');
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CorePermissionSeeder::class);
        config(['telephony.enabled' => true]);
        $this->app->register(TelephonyServiceProvider::class);
        $this->app['router']->getRoutes()->refreshNameLookups();
        Storage::fake('local');
        $this->admin = User::factory()->create(['status' => 'active']);
        $role = Role::query()->create(['name' => 'Phone settings', 'code' => 'phone-settings', 'is_active' => true]);
        $role->permissions()->attach(Permission::query()->where('code', 'settings.manage')->firstOrFail()->id, ['scope' => 'organization']);
        $this->admin->roles()->attach($role);
        Extension::query()->create(['number' => '1001', 'label' => 'Operator', 'owner_type' => 'user', 'user_id' => $this->admin->id, 'is_active' => true]);
    }

    private function wave(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('prompt.wav', 'RIFF'.pack('V', 32036).'WAVEfmt '.pack('VvvVVvv', 16, 1, 1, 8000, 16000, 2, 16).'data'.pack('V', 32000).str_repeat("\0", 32000));
    }

    public function test_private_audio_configuration_and_device_asset_delivery(): void
    {
        $this->actingAs($this->admin)->get(route('telephony.scenarios'))->assertOk();
        foreach (['no_answer', 'recording'] as $role) {
            $this->post(route('telephony.scenarios.audio.save', $role), ['audio' => $this->wave()])->assertSessionHas('success');
            $this->get(route('telephony.scenarios.audio', $role))->assertOk()->assertHeader('Content-Type', 'audio/wav');
        }
        $manifest = app(PbxConfigurationService::class)->manifest();
        $this->assertSame('no_answer.wav', $manifest['call_flow']['audio']['no_answer']['file']);
        $this->assertArrayNotHasKey('path', $manifest['call_flow']['audio']['no_answer']);
        $this->assertMatchesRegularExpression('/\A[a-f0-9]{64}\z/', $manifest['call_flow']['audio']['recording']['sha256']);
        $token = bin2hex(random_bytes(32));
        Device::query()->create(['name' => 'PBX', 'status' => 'linked', 'token_hash' => hash('sha256', $token)]);
        $this->get(route('telephony.agent.prompts', 'recording'))->assertUnauthorized();
        $this->get(route('telephony.agent.prompts', 'recording'), ['Authorization' => 'Bearer '.$token])->assertOk();
        $this->get(route('telephony.agent.prompts', 'unknown'), ['Authorization' => 'Bearer '.$token])->assertNotFound();
        $this->get(route('telephony.agent.configuration'), ['Authorization' => 'Bearer '.$token])->assertStatus(409)->assertJsonPath('error', 'configuration_agent_upgrade_required');
        $this->post(route('telephony.agent.heartbeat'), ['runtime_state' => 'stopped', 'agent_protocol' => 2], ['Authorization' => 'Bearer '.$token])->assertOk();
        $this->get(route('telephony.agent.configuration'), ['Authorization' => 'Bearer '.$token])->assertOk();
        $this->post(route('telephony.agent.heartbeat'), ['runtime_state' => 'stopped'], ['Authorization' => 'Bearer '.$token])->assertOk();
        $this->get(route('telephony.agent.configuration'), ['Authorization' => 'Bearer '.$token])->assertStatus(409);
        $this->actingAs(User::factory()->create(['status' => 'active']))->get(route('telephony.scenarios'))->assertForbidden();
        $this->get(route('telephony.scenarios.audio', 'recording'))->assertForbidden();
    }

    public function test_scenario_requires_safe_keys_active_operator_and_choice_prompts(): void
    {
        $data = ['ring_seconds' => 30, 'unavailable_action' => 'voicemail', 'operator_number' => '1001', 'voicemail_key' => '1', 'operator_key' => '0', 'menu_timeout' => 8, 'message_seconds' => 120];
        $this->actingAs($this->admin)->post(route('telephony.scenarios.save'), $data)->assertSessionHasErrors('unavailable_action');
        foreach (['no_answer', 'recording'] as $role) {
            $this->post(route('telephony.scenarios.audio.save', $role), ['audio' => $this->wave()])->assertSessionHas('success');
        }
        $this->post(route('telephony.scenarios.save'), array_replace($data, ['operator_key' => '1']))->assertSessionHasErrors('operator_key');
        $this->post(route('telephony.scenarios.save'), array_replace($data, ['operator_number' => '9999']))->assertSessionHasErrors('operator_number');
        $this->post(route('telephony.scenarios.save'), array_replace($data, ['message_seconds' => 999]))->assertSessionHasErrors('message_seconds');
        $this->post(route('telephony.scenarios.save'), $data)->assertSessionHas('success');
        $this->assertSame('voicemail', app(PbxConfigurationService::class)->manifest()['call_flow']['unavailable_action']);
        $this->post(route('telephony.scenarios.audio.save', 'recording'), ['audio' => UploadedFile::fake()->createWithContent('bad.wav', 'not wave')])->assertSessionHasErrors();
    }
}
