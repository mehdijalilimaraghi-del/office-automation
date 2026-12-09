<?php

namespace Tests\Feature\Modules\Telephony;

use App\Core\Departments\Models\Department;
use App\Core\Permissions\Models\Permission;
use App\Core\Roles\Models\Role;
use App\Core\Settings\Services\SystemSettingsService;
use App\Models\User;
use App\Modules\Notifications\Notifications\FaxNotification;
use App\Modules\Telephony\Models\Device;
use App\Modules\Telephony\Models\Fax;
use App\Modules\Telephony\Providers\TelephonyServiceProvider;
use Database\Seeders\CorePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class FaxTest extends TestCase
{
    use RefreshDatabase;

    private string $token;

    public function test_fax_retry_requires_confirmation_is_bounded_and_never_duplicates_an_active_attempt(): void
    {
        $manager = $this->user('settings.manage');
        app(SystemSettingsService::class)->set(['telephony.fax' => json_encode(['enabled' => true])]);
        $device = Device::query()->firstOrFail();
        $this->actingAs($manager)->post(route('telephony.faxes.dispatch.store'), [
            'device_id' => $device->id, 'subject' => 'Contract', 'destination_number' => '02112345678', 'destination_extension' => '105#', 'extension_wait_seconds' => 7, 'document' => $this->pdf(),
        ])->assertRedirect()->assertSessionHasNoErrors();
        $root = \App\Modules\Telephony\Models\FaxJob::query()->firstOrFail();
        $headers = ['Authorization' => 'Bearer '.$this->token];
        $claim = (string) Str::uuid();
        $this->postJson(route('telephony.agent.fax-jobs.claim'), ['claim_key' => $claim], $headers)->assertOk()->assertJsonPath('job', null);
        $this->postJson(route('telephony.agent.fax-jobs.claim'), ['claim_key' => $claim, 'supports_destination_extension' => true], $headers)
            ->assertOk()->assertJsonPath('job.destination_extension', '105#')->assertJsonPath('job.extension_wait_seconds', 7);
        $root->update(['status' => 'failed']);
        $url = route('telephony.faxes.dispatch.retry', $root);
        $this->post($url)->assertSessionHasErrors('confirmed');
        $this->post($url, ['confirmed' => true])->assertRedirect()->assertSessionHas('success');
        $second = \App\Modules\Telephony\Models\FaxJob::query()->latest('id')->firstOrFail();
        $this->assertSame(2, $second->attempt_number);
        $this->assertSame('105#', $second->destination_extension);
        $this->assertSame(7, $second->extension_wait_seconds);
        $this->assertSame($root->source_path, $second->source_path);
        $this->assertSame($root->source_sha256, $second->source_sha256);
        $this->post($url, ['confirmed' => true])->assertConflict();
        $second->update(['status' => 'reviewed']);
        $this->post(route('telephony.faxes.dispatch.retry', $second), ['confirmed' => true])->assertSessionHas('success');
        $third = \App\Modules\Telephony\Models\FaxJob::query()->latest('id')->firstOrFail();
        $this->assertSame(3, $third->attempt_number);
        $third->update(['status' => 'failed']);
        $this->post(route('telephony.faxes.dispatch.retry', $third), ['confirmed' => true])->assertConflict();
        $this->assertDatabaseCount('telephony_fax_jobs', 3);
        $this->assertCount(1, Storage::disk('local')->allFiles('telephony/fax-jobs'));
    }

    public function test_destination_extension_rejects_commands_and_unbounded_wait(): void
    {
        $manager = $this->user('settings.manage');
        app(SystemSettingsService::class)->set(['telephony.fax' => json_encode(['enabled' => true])]);
        $device = Device::query()->firstOrFail();
        $this->actingAs($manager)->post(route('telephony.faxes.dispatch.store'), [
            'device_id' => $device->id, 'subject' => 'Contract', 'destination_number' => '02112345678',
            'destination_extension' => '105;ATH', 'extension_wait_seconds' => 61, 'document' => $this->pdf(),
        ])->assertSessionHasErrors(['destination_extension', 'extension_wait_seconds']);
        $this->assertDatabaseCount('telephony_fax_jobs', 0);
    }

    public function test_received_fax_prepares_a_private_incoming_form_without_registering_a_letter(): void
    {
        $secretary = $this->user();
        $role = $secretary->roles()->firstOrFail();
        $role->permissions()->attach(Permission::query()->where('code', 'correspondence.create')->firstOrFail()->id, ['scope' => 'organization']);
        $this->secretariat($secretary);
        $id = $this->receive($this->data())->assertOk()->json('fax_id');
        $record = Fax::query()->findOrFail($id);
        $before = Storage::disk('local')->get($record->document_path);
        $response = $this->actingAs($secretary)->post(route('telephony.faxes.prepare-letter', $id))->assertRedirect();
        $url = $response->headers->get('Location');
        parse_str(parse_url($url, PHP_URL_QUERY), $query);
        $this->assertArrayHasKey('prepared_pdf', $query);
        $staging = app(\App\Modules\Documents\Services\ScannerStagingService::class);
        $upload = $staging->readyUpload('correspondence', $query['prepared_pdf'], $secretary);
        $this->assertNotNull($upload);
        $this->assertSame($before, Storage::disk('local')->get($upload['path']));
        $this->assertSame($before, Storage::disk('local')->get($record->document_path));
        $this->assertNull($staging->readyUpload('correspondence', $query['prepared_pdf'], $this->user()));
        $this->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page->component('Correspondence/Create')
            ->where('preparedPdf.token', $query['prepared_pdf']));
        $this->assertDatabaseCount('correspondences', 0);
        $this->actingAs($this->user())->post(route('telephony.faxes.prepare-letter', $id))->assertForbidden();
    }

    public function test_dispatch_claim_start_and_completion_are_bound_and_idempotent(): void
    {
        app(SystemSettingsService::class)->set(['telephony.fax' => json_encode(['enabled' => true])]);
        $device = Device::query()->firstOrFail();
        $job = \App\Modules\Telephony\Models\FaxJob::query()->create([
            'public_id' => (string) Str::uuid(), 'device_id' => $device->id, 'subject' => 'Test fax',
            'destination_number' => '02112345678', 'source_path' => 'private/test.pdf',
            'source_kind' => 'pdf', 'source_sha256' => str_repeat('a', 64),
        ]);
        $headers = ['Authorization' => 'Bearer '.$this->token];
        $claim = (string) Str::uuid();
        $this->postJson(route('telephony.agent.fax-jobs.claim'), ['claim_key' => $claim], $headers)->assertOk()->assertJsonPath('job.id', $job->id);
        $this->postJson(route('telephony.agent.fax-jobs.claim'), ['claim_key' => $claim], $headers)->assertOk()->assertJsonPath('job.id', $job->id);
        $this->postJson(route('telephony.agent.fax-jobs.claim'), ['claim_key' => (string) Str::uuid()], $headers)->assertOk()->assertJsonPath('job', null);
        $attempt = (string) Str::uuid();
        $start = ['attempt_id' => $attempt, 'prepared_sha256' => str_repeat('b', 64)];
        $url = route('telephony.agent.fax-jobs.start', $job);
        $this->postJson($url, $start, [...$headers, 'X-Office-Fax-Claim' => (string) Str::uuid()])->assertNotFound();
        $headers['X-Office-Fax-Claim'] = $claim;
        $this->postJson($url, $start, $headers)->assertOk()->assertJsonPath('job.status', 'sending');
        $this->postJson($url, $start, $headers)->assertOk();
        $this->postJson($url, [...$start, 'attempt_id' => (string) Str::uuid()], $headers)->assertConflict();
        $job->refresh()->update(['started_at' => now()->subHours(2)]);
        $this->postJson(route('telephony.agent.fax-jobs.claim'), ['claim_key' => (string) Str::uuid()], $headers)->assertOk()->assertJsonPath('job', null);
        $this->assertSame('needs_review', $job->fresh()->status);
        $this->postJson(route('telephony.agent.fax-jobs.claim'), ['claim_key' => $claim], $headers)->assertOk()->assertJsonPath('job.status', 'needs_review');
        $fax = Fax::query()->create([
            'external_id' => (string) Str::uuid(), 'device_id' => $device->id, 'department_id' => $this->secretariat($this->user())->id, 'direction' => 'outgoing',
            'success' => true, 'result_code' => 0, 'pages' => 1, 'destination_number' => '02112345678',
            'occurred_at' => now(), 'original_sha256' => str_repeat('b', 64), 'payload_hash' => str_repeat('c', 64),
        ]);
        $complete = route('telephony.agent.fax-jobs.complete', $job);
        $this->postJson($complete, ['attempt_id' => $attempt, 'fax_id' => $fax->id], $headers)->assertOk()->assertJsonPath('job.status', 'succeeded');
        $this->postJson($complete, ['attempt_id' => $attempt, 'fax_id' => $fax->id], $headers)->assertOk();
        $this->assertSame((int) $fax->id, (int) $job->fresh()->fax_id);
    }

    public function test_cancelled_dispatch_cannot_start_and_source_is_private(): void
    {
        $manager = $this->user('settings.manage');
        app(SystemSettingsService::class)->set(['telephony.fax' => json_encode(['enabled' => true])]);
        $device = Device::query()->firstOrFail();
        $this->actingAs($manager)->post(route('telephony.faxes.dispatch.store'), [
            'device_id' => $device->id, 'subject' => 'Contract', 'destination_number' => '02112345678', 'document' => $this->pdf(),
        ])->assertRedirect()->assertSessionHasNoErrors();
        $job = \App\Modules\Telephony\Models\FaxJob::query()->firstOrFail();
        $headers = ['Authorization' => 'Bearer '.$this->token, 'X-Office-Fax-Claim' => (string) Str::uuid()];
        $this->getJson(route('telephony.agent.fax-jobs.source', $job), $headers)->assertNotFound();
        $this->postJson(route('telephony.agent.fax-jobs.claim'), ['claim_key' => $headers['X-Office-Fax-Claim']], $headers)->assertOk();
        $this->get(route('telephony.agent.fax-jobs.source', $job), $headers)->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $this->actingAs($manager)->post(route('telephony.faxes.dispatch.cancel', $job))->assertRedirect();
        $this->postJson(route('telephony.agent.fax-jobs.start', $job), ['attempt_id' => (string) Str::uuid(), 'prepared_sha256' => str_repeat('a', 64)], $headers)->assertConflict();
        $this->getJson(route('telephony.agent.fax-jobs.source', $job), $headers)->assertConflict();
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CorePermissionSeeder::class);
        config(['telephony.enabled' => true]);
        $this->app->register(TelephonyServiceProvider::class);
        $this->app['router']->getRoutes()->refreshNameLookups();
        Storage::fake('local');Notification::fake();
        $this->token = bin2hex(random_bytes(32));
        Device::query()->create(['name' => 'Fax line', 'status' => 'linked', 'token_hash' => hash('sha256', $this->token)]);
    }

    private function user(string $permission = 'correspondence.view'): User
    {
        $user = User::factory()->create(['status' => 'active']);
        $code = 'fax-'.Str::random(10);
        $role = Role::query()->create(['name' => $code, 'code' => $code, 'is_active' => true]);
        $role->permissions()->attach(Permission::query()->where('code', $permission)->firstOrFail()->id, ['scope' => 'organization']);
        $user->roles()->attach($role);

        return $user;
    }

    private function secretariat(User $manager): Department
    {
        $department = Department::query()->create(['name' => 'Secretariat', 'manager_id' => $manager->id, 'is_active' => true]);
        app(SystemSettingsService::class)->set(['organization.department_roles.secretariat' => (string) $department->id]);

        return $department;
    }

    private function tiff(string $replacement = ''): UploadedFile
    {
        $entries = '';
        foreach ([256 => [4, 8], 257 => [4, 1], 258 => [3, 1], 259 => [3, 1], 262 => [3, 1], 273 => [4, 110], 277 => [3, 1], 279 => [4, 1]] as $tag => [$type, $value]) {
            $entries .= pack('vvVV', $tag, $type, 1, $value);
        }

        return UploadedFile::fake()->createWithContent('fax.tif', $replacement ?: 'II'.pack('vVv', 42, 8, 8).$entries.pack('V', 0)."\xAA");
    }

    private function pdf(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('fax.pdf', "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\n%%EOF\n");
    }

    private function data(): array
    {
        return ['external_id' => (string) Str::uuid(), 'direction' => 'incoming', 'success' => true, 'result_code' => 0,
            'pages' => 1, 'source_number' => '+982112345678', 'occurred_at' => now()->subMinute()->toISOString()];
    }

    private function receive(array $data, ?UploadedFile $original = null)
    {
        return $this->post(route('telephony.agent.faxes'), [...$data, 'original' => $original ?? $this->tiff(), 'document' => $this->pdf()],
            ['Accept' => 'application/json', 'Authorization' => 'Bearer '.$this->token]);
    }

    public function test_missing_secretariat_retains_delivery_until_a_real_destination_exists(): void
    {
        $data = $this->data();
        $this->receive($data)->assertUnprocessable()->assertJsonValidationErrors('secretariat');
        $this->assertDatabaseCount('telephony_faxes', 0);$this->assertSame([], Storage::disk('local')->allFiles('telephony/faxes'));
        $secretary = $this->user();$department = $this->secretariat($secretary);
        $id = $this->receive($data)->assertOk()->json('fax_id');
        $this->assertDatabaseHas('telephony_faxes', ['id' => $id, 'department_id' => $department->id, 'pages' => 1]);
        Notification::assertSentTo($secretary, FaxNotification::class);
        $this->assertCount(2, Storage::disk('local')->allFiles('telephony/faxes'));
        $this->receive($data)->assertOk()->assertJsonPath('fax_id', $id);
        Notification::assertCount(1);$this->assertDatabaseCount('telephony_faxes', 1);
        $this->receive(array_replace($data, ['source_number' => '+982188888888']))->assertStatus(409);
        $department->update(['is_active' => false]);
        $this->receive($data)->assertOk()->assertJsonPath('fax_id', $id);
        $this->assertCount(2, Storage::disk('local')->allFiles('telephony/faxes'));
    }

    public function test_only_current_secretariat_and_administrator_can_read_private_faxes(): void
    {
        $secretary = $this->user();$unit = $this->secretariat($secretary);$outsider = $this->user();
        $id = $this->receive($this->data())->assertOk()->json('fax_id');
        $this->actingAs($outsider)->get(route('telephony.faxes.index'))->assertForbidden();
        $this->get(route('telephony.faxes.document', $id))->assertForbidden();
        $this->actingAs($secretary)->get(route('telephony.faxes.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Telephony/Faxes')->where('records.total', 1)->missing('records.data.0.document_path')->missing('records.data.0.payload_hash'));
        $this->get(route('telephony.faxes.show', $id))->assertOk();
        $this->get(route('telephony.faxes.document', $id))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get(route('telephony.faxes.document', ['fax' => $id, 'original' => 1]))->assertOk()->assertHeader('Content-Type', 'image/tiff');
        $unit->update(['manager_id' => $outsider->id]);
        $this->get(route('telephony.faxes.document', $id))->assertForbidden();
        $this->actingAs($this->user('settings.manage'))->get(route('telephony.faxes.document', $id))->assertOk();
        config(['telephony.enabled' => false]);
        $this->get(route('telephony.faxes.document', $id))->assertNotFound();
        $this->receive($this->data())->assertNotFound();
    }

    public function test_fax_documents_pages_provider_result_and_device_authentication_are_verified(): void
    {
        $this->secretariat($this->user());$data = $this->data();
        $this->post(route('telephony.agent.faxes'), $data, ['Accept' => 'application/json'])->assertUnauthorized();
        $this->receive($data, $this->tiff('not tiff'))->assertUnprocessable()->assertJsonValidationErrors('original');
        $this->receive(array_replace($data, ['pages' => 2]))->assertUnprocessable()->assertJsonValidationErrors('pages');
        $this->receive(array_replace($data, ['result_code' => 1]))->assertUnprocessable();
        $this->receive(array_replace($data, ['occurred_at' => now()->addDay()->toISOString()]))->assertUnprocessable();
        $this->assertDatabaseCount('telephony_faxes', 0);$this->assertSame([], Storage::disk('local')->allFiles('telephony/faxes'));
        Device::query()->firstOrFail()->update(['status' => 'revoked']);
        $this->receive($data)->assertUnauthorized();
    }

    public function test_partial_document_is_retained_without_claiming_a_successful_transfer(): void
    {
        $secretary = $this->user();$this->secretariat($secretary);
        $data = array_replace($this->data(), ['success' => false, 'result_code' => 49, 'pages' => 0]);
        $id = $this->receive($data)->assertOk()->json('fax_id');
        $fax = Fax::query()->findOrFail($id);
        $this->assertFalse($fax->success);$this->assertSame(0, $fax->pages);$this->assertNotNull($fax->document_path);
        $this->actingAs($secretary)->get(route('telephony.faxes.document', $id))->assertOk();
        Notification::assertSentTo($secretary, FaxNotification::class);
    }

    public function test_fax_settings_do_not_replace_voice_numbers_or_remove_routed_destinations(): void
    {
        $admin = $this->user('settings.manage');
        \App\Modules\Telephony\Models\Extension::query()->create(['number' => '1001', 'label' => 'Voice', 'owner_type' => 'user', 'user_id' => $admin->id, 'is_active' => true]);
        $data = ['enabled' => true, 'auto_detect' => false, 'number' => '9195', 'ident' => '+982112345678', 'header' => 'Office', 'max_seconds' => 600];
        $this->actingAs($admin)->get(route('telephony.fax-settings'))->assertOk();
        $this->post(route('telephony.fax-settings.save'), array_replace($data, ['number' => '1001']))->assertSessionHasErrors('number');
        $this->post(route('telephony.fax-settings.save'), $data)->assertSessionHas('success');
        app(SystemSettingsService::class)->set(['telephony.call_flow' => json_encode(['incoming_mode' => 'extension', 'incoming_number' => '9195'])]);
        $this->post(route('telephony.fax-settings.save'), array_replace($data, ['enabled' => false]))->assertSessionHasErrors('number');
        $this->assertTrue(app(\App\Modules\Telephony\Services\FaxConfigurationService::class)->settings()['enabled']);
    }
}
