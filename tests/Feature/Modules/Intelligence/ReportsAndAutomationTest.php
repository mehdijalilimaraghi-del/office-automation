<?php

namespace Tests\Feature\Modules\Intelligence;

use App\Core\Departments\Models\Department;
use App\Core\ExternalParties\Models\ExternalOrganization;
use App\Core\Permissions\Models\Permission;
use App\Core\Roles\Models\Role;
use App\Models\User;
use App\Modules\Email\Contracts\EmailSender;
use App\Modules\Email\Contracts\MailboxGateway;
use App\Modules\Email\Models\EmailAccount;
use App\Modules\Email\Models\EmailDraft;
use App\Modules\Intelligence\Contracts\DnsResolver;
use App\Modules\Intelligence\Models\AutomationEvent;
use App\Modules\Intelligence\Models\AutomationRule;
use App\Modules\Intelligence\Models\AutomationRun;
use App\Modules\Intelligence\Models\CrmCallLink;
use App\Modules\Intelligence\Models\IdentityLink;
use App\Modules\Intelligence\Models\IntegrationJob;
use App\Modules\Intelligence\Models\IntegrationProvider;
use App\Modules\Intelligence\Models\IntelligenceSetting;
use App\Modules\Intelligence\Models\SlaCase;
use App\Modules\Intelligence\Services\AutomationEvents;
use App\Modules\Intelligence\Services\AutomationRules;
use App\Modules\Intelligence\Services\AutomationRunner;
use App\Modules\Intelligence\Services\CrmCalls;
use App\Modules\Intelligence\Services\EndpointPolicy;
use App\Modules\Intelligence\Services\IntegrationDispatcher;
use App\Modules\Intelligence\Services\IntegrationGateway;
use App\Modules\Intelligence\Services\IntegrationStorage;
use App\Modules\Intelligence\Services\LiveCrmCalls;
use App\Modules\Intelligence\Services\OperationalReports;
use App\Modules\Intelligence\Services\OrganizationIdentity;
use App\Modules\Intelligence\Services\SlaService;
use App\Modules\Intelligence\Services\SourceCatalog;
use App\Modules\Operations\Models\BusinessRequest;
use App\Modules\Sales\Models\Customer;
use App\Modules\Sales\Models\SalesSetting;
use App\Modules\Tasks\Models\Task;
use App\Modules\Telephony\Models\CallRecord;
use App\Modules\Telephony\Models\Device;
use App\Modules\Telephony\Models\Extension;
use App\Modules\Telephony\Providers\TelephonyServiceProvider;
use Firebase\JWT\JWT;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class ReportsAndAutomationTest extends TestCase
{
    use RefreshDatabase;

    private User $manager;

    private User $employee;

    private User $other;

    private Department $unit;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->manager = User::factory()->create(['status' => 'active']);
        $this->employee = User::factory()->create(['status' => 'active']);
        $this->other = User::factory()->create(['status' => 'active']);
        $this->unit = Department::create(['name' => 'Operations analytics', 'is_active' => true, 'manager_id' => $this->manager->id]);
        $this->employee->departments()->attach($this->unit->id);
        $this->grant($this->manager, ['tasks.view' => 'organization', 'tasks.create' => 'organization', 'workflows.create' => 'organization']);
        $this->grant($this->employee, ['tasks.view' => 'own']);
    }

    private function grant(User $u, array $codes): void
    {
        $role = Role::create(['name' => 'Analytics role '.$u->id, 'code' => 'ANALYTICS_'.$u->id, 'is_active' => true]);
        foreach ($codes as $code => $scope) {
            $p = Permission::firstOrCreate(['code' => $code], ['name' => $code, 'module' => strtok($code, '.')]);
            $role->permissions()->attach($p->id, ['scope' => $scope]);
        }$u->roles()->attach($role->id);
    }

    public function test_integration_delivery_is_idempotent_and_rechecks_provider_revision(): void
    {
        $this->grantIntegrationPermission();
        $this->app->bind(DnsResolver::class, fn () => new class implements DnsResolver
        {
            public function addresses(string $host): array
            {
                return ['93.184.216.34'];
            }
        });
        Http::fake(['https://integration.example/events' => Http::response([], 200)]);
        $provider = IntegrationProvider::create(['owner_id' => $this->manager->id, 'name' => 'Test delivery', 'driver' => 'webhook', 'configuration' => ['endpoint' => 'https://integration.example/events', 'allowed_hosts' => ['integration.example']], 'secrets' => ['bearer_token' => 'synthetic-secret'], 'is_active' => true]);
        $gateway = app(IntegrationGateway::class);
        $job = $gateway->queue($this->manager, $provider->id, 'test-one', ['event' => 'synthetic']);
        $this->assertSame($job->id, $gateway->queue($this->manager, $provider->id, 'test-one', ['event' => 'synthetic'])->id);
        $this->assertSame(1, app(IntegrationDispatcher::class)->dispatch());
        $this->assertSame('confirmed', $job->fresh()->status);
        $this->assertSame(0, app(IntegrationDispatcher::class)->dispatch());
        Http::assertSentCount(1);
        $second = $gateway->queue($this->manager, $provider->id, 'test-two', ['event' => 'synthetic']);
        $provider->increment('revision');
        app(IntegrationDispatcher::class)->dispatch();
        $this->assertSame('cancelled', $second->fresh()->status);
        Http::assertSentCount(1);
        $this->assertStringNotContainsString('synthetic-secret', json_encode($provider->fresh()->toArray()));
    }

    public function test_uncertain_delivery_without_idempotency_is_never_replayed(): void
    {
        $this->grantIntegrationPermission();
        $this->app->bind(DnsResolver::class, fn () => new class implements DnsResolver
        {
            public function addresses(string $host): array
            {
                return ['93.184.216.34'];
            }
        });
        Http::fake(['*' => Http::response([], 503)]);
        $provider = IntegrationProvider::create(['owner_id' => $this->manager->id, 'name' => 'Uncertain', 'driver' => 'webhook', 'configuration' => ['endpoint' => 'https://integration.example/events', 'allowed_hosts' => ['integration.example']], 'secrets' => [], 'is_active' => true]);
        $job = app(IntegrationGateway::class)->queue($this->manager, $provider->id, 'uncertain', ['event' => 'synthetic']);
        app(IntegrationDispatcher::class)->dispatch();
        $this->assertSame('unknown', $job->fresh()->status);
        app(IntegrationDispatcher::class)->dispatch();
        Http::assertSentCount(1);
    }

    public function test_integration_settings_are_owner_scoped_and_do_not_return_secrets(): void
    {
        $this->grantIntegrationPermission();
        $provider = IntegrationProvider::create(['owner_id' => $this->manager->id, 'name' => 'Private provider', 'driver' => 'webhook', 'configuration' => ['endpoint' => 'https://integration.example/events', 'allowed_hosts' => ['integration.example']], 'secrets' => ['bearer_token' => 'never-return-this'], 'is_active' => false]);
        $this->actingAs($this->employee)->get(route('intelligence.integrations'))->assertForbidden();
        $this->actingAs($this->manager)->get(route('intelligence.integrations'))->assertOk()->assertDontSee('never-return-this');
        $this->actingAs($this->manager)->get(route('intelligence.rules'))->assertOk();
    }

    public function test_intelligence_pages_render_browser_fixtures(): void
    {
        $this->grantIntegrationPermission();
        $origin = getenv('OFFICE_INTELLIGENCE_UI_ORIGIN');
        if ($origin) {
            URL::forceRootUrl($origin);
        }
        $this->task(['title' => 'پیگیری درخواست مشتری و هماهنگی واحد طراحی', 'status' => 'todo']);
        $dir = getenv('OFFICE_INTELLIGENCE_UI_DIR');
        $this->actingAs($this->manager);
        foreach (['intelligence-index' => 'intelligence.index', 'intelligence-sla' => 'intelligence.sla', 'intelligence-rules' => 'intelligence.rules', 'intelligence-integrations' => 'intelligence.integrations', 'intelligence-identity' => 'intelligence.identity', 'system-health' => 'system.health'] as $name => $route) {
            $response = $this->get(route($route))->assertOk();
            if ($dir) {
                file_put_contents($dir.'/'.$name.'.html', $response->getContent());
            }
        }
    }

    public function test_automation_chain_depth_is_bounded_and_context_restored(): void
    {
        $source = $this->task(['status' => 'completed']);
        $events = app(AutomationEvents::class);
        $event = $events->withinChain(8, fn () => $events->capture('task.completed', 'task', $source));
        $this->assertSame(8, $event->depth);
        $this->assertSame(0, $events->fanout());
        $this->assertSame(0, $events->capture('task.completed', 'task', $source)->depth);
        $this->expectException(\DomainException::class);
        $events->withinChain(9, fn () => null);
    }

    public function test_crm_call_matches_normalized_number_only_when_unique_and_authorized(): void
    {
        $this->grantIntegrationPermission();
        config(['telephony.enabled' => true]);
        $this->app->register(TelephonyServiceProvider::class);
        $this->app['router']->getRoutes()->refreshNameLookups();
        $setting = IntelligenceSetting::find(1);
        $setting->update(['configuration' => ['pbx_crm_enabled' => true]]);
        $organization = ExternalOrganization::create(['name' => 'مشتری آزمایشی', 'phone' => '09360000001', 'status' => 'active']);
        $customer = Customer::create(['name' => $organization->name, 'department_id' => $this->unit->id, 'external_organization_id' => $organization->id, 'owner_id' => $this->manager->id, 'is_active' => true]);
        $revision = DB::table('telephony_configuration_revisions')->insertGetId(['revision' => str_repeat('a', 64), 'manifest' => '{}', 'created_at' => now(), 'updated_at' => now()]);
        $call = CallRecord::create(['external_id' => (string) Str::uuid(), 'configuration_revision_id' => $revision, 'direction' => 'incoming', 'result' => 'answered', 'caller_number' => '989360000001', 'started_at' => now(), 'ended_at' => now(), 'duration_seconds' => 5, 'connected_seconds' => 5, 'payload_hash' => str_repeat('b', 64)]);
        $service = app(CrmCalls::class);
        $this->assertSame($customer->id, $service->projection($this->manager, [$call])[$call->id]['id']);
        $this->assertSame([], $service->projection($this->employee, [$call]));
        $secondOrganization = ExternalOrganization::create(['name' => 'شماره مشترک', 'phone' => '+989360000001', 'status' => 'active']);
        Customer::create(['name' => $secondOrganization->name, 'department_id' => $this->unit->id, 'external_organization_id' => $secondOrganization->id, 'owner_id' => $this->manager->id, 'is_active' => true]);
        $this->assertSame($customer->id, $service->projection($this->manager, [$call])[$call->id]['id']);
        $ambiguous = $call->replicate();
        $ambiguous->external_id = (string) Str::uuid();
        $ambiguous->save();
        $this->assertSame([], $service->projection($this->manager, [$ambiguous]));
        $this->assertCount(1, $service->history($this->manager, $customer));
        $organization->update(['phone' => '09121112222']);
        $this->assertCount(1, $service->history($this->manager, $customer));
        $this->assertSame([], $service->history($this->employee, $customer));
        $this->actingAs($this->manager)->get(route('sales.customers.show', $customer->id))->assertOk()->assertInertia(fn ($page) => $page->has('callHistory', 1));
        $setting->update(['configuration' => ['pbx_crm_enabled' => false]]);
        $this->assertSame([], $service->projection($this->manager, [$call]));
    }

    public function test_organization_identity_uses_pkce_nonce_and_explicit_account_mapping(): void
    {
        $this->grantIntegrationPermission();
        URL::forceRootUrl('https://office.example');
        URL::forceScheme('https');
        $this->app->bind(DnsResolver::class, fn () => new class implements DnsResolver
        {
            public function addresses(string $host): array
            {
                return ['93.184.216.34'];
            }
        });
        $provider = IntegrationProvider::create(['owner_id' => $this->manager->id, 'name' => 'Organization identity', 'driver' => 'oidc', 'configuration' => ['issuer' => 'https://identity.example', 'client_id' => 'office-client', 'allowed_hosts' => ['identity.example'], 'token_auth_method' => 'none', 'allow_lan' => false], 'secrets' => [], 'is_active' => true]);
        IdentityLink::create(['provider_id' => $provider->id, 'user_id' => $this->employee->id, 'subject' => 'existing-subject', 'subject_hash' => hash('sha256', 'existing-subject'), 'is_active' => true]);
        $config = tempnam(sys_get_temp_dir(), 'identity-key-');
        file_put_contents($config, "[req]\ndistinguished_name=dn\n[dn]\n");
        try {
            $options = ['config' => $config, 'private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA];
            $key = openssl_pkey_new($options);
            $this->assertNotFalse($key);
            openssl_pkey_export($key, $private, null, $options);
        } finally {
            unlink($config);
        }$details = openssl_pkey_get_details($key);
        $encode = fn ($v) => rtrim(strtr(base64_encode($v), '+/', '-_'), '=');
        $jwk = ['kty' => 'RSA', 'kid' => 'synthetic', 'alg' => 'RS256', 'use' => 'sig', 'n' => $encode($details['rsa']['n']), 'e' => $encode($details['rsa']['e'])];
        $metadata = ['issuer' => 'https://identity.example', 'authorization_endpoint' => 'https://identity.example/authorize', 'token_endpoint' => 'https://identity.example/token', 'jwks_uri' => 'https://identity.example/keys', 'response_types_supported' => ['code'], 'id_token_signing_alg_values_supported' => ['RS256'], 'code_challenge_methods_supported' => ['S256'], 'token_endpoint_auth_methods_supported' => ['none']];
        $query = [];
        Http::fake(function ($request) use ($metadata, $jwk, $private, &$query, $encode) {
            if (str_ends_with($request->url(), 'openid-configuration')) {
                return Http::response($metadata);
            }if (str_ends_with($request->url(), '/keys')) {
                return Http::response(['keys' => [$jwk]]);
            }if (str_ends_with($request->url(), '/token')) {
                $this->assertSame($query['code_challenge'], $encode(hash('sha256', $request['code_verifier'], true)));
                $jwt = JWT::encode(['iss' => 'https://identity.example', 'aud' => 'office-client', 'sub' => 'existing-subject', 'iat' => time(), 'exp' => time() + 300, 'nonce' => $query['nonce']], $private, 'RS256', 'synthetic');

                return Http::response(['id_token' => $jwt]);
            }throw new \RuntimeException('Unexpected synthetic endpoint');
        });
        $start = $this->get(route('intelligence.identity.start', $provider->id))->assertRedirect();
        parse_str(parse_url($start->headers->get('Location'), PHP_URL_QUERY), $query);
        $this->assertSame('S256', $query['code_challenge_method']);
        $validClaims = ['iss' => 'https://identity.example', 'aud' => 'office-client', 'sub' => 'existing-subject', 'iat' => time(), 'exp' => time() + 300, 'nonce' => $query['nonce']];
        foreach ([['nonce' => 'wrong-nonce'], ['aud' => 'another-client'], ['iss' => 'https://other.example'], ['azp' => 'other-client']] as $invalid) {
            $token = JWT::encode(array_replace($validClaims, $invalid), $private, 'RS256', 'synthetic');
            try {
                app(OrganizationIdentity::class)->verify($provider, $metadata, $token, $query['nonce']);
                $this->fail('Invalid identity claims must be rejected');
            } catch (\DomainException $error) {
                $this->assertSame('identity_claims_invalid', $error->getMessage());
            }
        }

        $this->get(route('intelligence.identity.callback', ['state' => $query['state'], 'code' => 'synthetic-code']))->assertRedirect(route('dashboard', absolute: false));
        $this->assertAuthenticatedAs($this->employee);
        $this->assertFalse($this->employee->hasPermission('settings.manage'));
        Auth::logout();
        $this->get(route('intelligence.identity.callback', ['state' => $query['state'], 'code' => 'synthetic-code']))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_sms_driver_sends_only_configured_recipient_and_message(): void
    {
        $this->grantIntegrationPermission();
        $this->app->bind(DnsResolver::class, fn () => new class implements DnsResolver
        {
            public function addresses(string $host): array
            {
                return ['93.184.216.34'];
            }
        });
        Http::fake(['*' => Http::response(['accepted' => true], 202)]);
        $provider = IntegrationProvider::create(['owner_id' => $this->manager->id, 'name' => 'Synthetic SMS', 'driver' => 'sms', 'configuration' => ['endpoint' => 'https://sms.example/send', 'allowed_hosts' => ['sms.example'], 'recipient' => 'synthetic-recipient', 'recipient_field' => 'destination', 'message_field' => 'message', 'message' => 'پیگیری رویداد سازمانی'], 'secrets' => ['bearer_token' => 'synthetic-key'], 'is_active' => true]);
        app(IntegrationGateway::class)->queue($this->manager, $provider->id, 'sms-one', ['event' => 'synthetic-private-source']);
        $this->assertSame(1, app(IntegrationDispatcher::class)->dispatch());
        Http::assertSent(fn ($request) => $request->data() === ['destination' => 'synthetic-recipient', 'message' => 'پیگیری رویداد سازمانی'] && $request->hasHeader('Idempotency-Key'));
        $this->assertSame('confirmed', IntegrationJob::first()->status);
    }

    public function test_private_storage_delivery_verifies_content_and_never_uses_public_disk(): void
    {
        $this->grantIntegrationPermission();
        Storage::fake('local');
        $provider = IntegrationProvider::create(['owner_id' => $this->manager->id, 'name' => 'Private event archive', 'driver' => 'storage', 'configuration' => ['disk' => 'local'], 'secrets' => [], 'is_active' => true]);
        $job = app(IntegrationGateway::class)->queue($this->manager, $provider->id, 'storage-one', ['event' => 'synthetic']);
        $this->assertSame(1, app(IntegrationDispatcher::class)->dispatch());
        $path = 'integration-events/'.$provider->id.'/'.$job->public_id.'.json';
        $disk = Storage::disk('local');
        $disk->assertExists($path);
        $contents = $disk->get($path);
        app(IntegrationStorage::class)->deliver($provider, $job);
        $this->assertSame($contents, $disk->get($path));
        $disk->put($path, 'conflicting-content');
        try {
            app(IntegrationStorage::class)->deliver($provider, $job);
            $this->fail('Existing content must not be overwritten');
        } catch (\DomainException $error) {
            $this->assertSame('storage_content_conflict', $error->getMessage());
        }
        $this->assertSame('conflicting-content', $disk->get($path));
        $this->expectException(ValidationException::class);
        app(IntegrationStorage::class)->validate('public');
    }

    public function test_email_driver_reuses_unit_mailbox_and_never_resends_uncertain_smtp(): void
    {
        $this->grantIntegrationPermission();
        $account = EmailAccount::create(['department_id' => $this->unit->id, 'name' => 'Synthetic unit', 'address' => 'unit@example.test', 'imap_host' => 'mail.example.test', 'imap_port' => 993, 'imap_encryption' => 'ssl', 'imap_username' => 'unit@example.test', 'imap_password' => 'synthetic-secret', 'smtp_host' => 'mail.example.test', 'smtp_port' => 587, 'smtp_encryption' => 'tls', 'sent_folder' => 'Sent', 'trash_folder' => 'Trash', 'is_active' => true]);
        $fail = false;
        $sender = \Mockery::mock(EmailSender::class);
        $sender->shouldReceive('send')->twice()->andReturnUsing(function () use (&$fail) {
            if ($fail) {
                throw new \RuntimeException('Synthetic SMTP uncertainty');
            }
        });
        $this->app->instance(EmailSender::class, $sender);
        $mailbox = \Mockery::mock(MailboxGateway::class);
        $mailbox->shouldReceive('appendSent')->once();
        $this->app->instance(MailboxGateway::class, $mailbox);
        $provider = IntegrationProvider::create(['owner_id' => $this->manager->id, 'name' => 'Unit email automation', 'driver' => 'email', 'configuration' => ['email_account_id' => $account->id, 'email_to' => ['recipient@example.test'], 'email_subject' => 'پیگیری رویداد', 'email_body' => 'پیام ثابت سازمانی'], 'secrets' => [], 'is_active' => true]);
        $gateway = app(IntegrationGateway::class);
        $first = $gateway->queue($this->manager, $provider->id, 'email-confirmed', ['event' => 'synthetic']);
        $this->assertSame(1, app(IntegrationDispatcher::class)->dispatch());
        $this->assertSame('confirmed', $first->fresh()->status);
        $this->assertNotNull($first->fresh()->email_draft_id);
        $fail = true;
        $second = $gateway->queue($this->manager, $provider->id, 'email-uncertain', ['event' => 'synthetic']);
        $this->assertSame(0, app(IntegrationDispatcher::class)->dispatch());
        $this->assertSame('unknown', $second->fresh()->status);
        $this->assertSame('needs_review', EmailDraft::find($second->fresh()->email_draft_id)->status);
        $this->assertSame(0, app(IntegrationDispatcher::class)->dispatch());
        $this->unit->update(['manager_id' => $this->other->id]);
        $this->expectException(HttpException::class);
        $gateway->assertAvailable($this->manager, $provider->id);
    }

    private function liveContext(): array
    {
        $this->grantIntegrationPermission();
        config(['telephony.enabled' => true]);
        $this->app->register(TelephonyServiceProvider::class);
        $this->app['router']->getRoutes()->refreshNameLookups();
        IntelligenceSetting::find(1)->update(['configuration' => ['pbx_crm_enabled' => true]]);
        $org = ExternalOrganization::create(['name' => 'Live customer', 'phone' => '09360000001', 'status' => 'active']);
        $customer = Customer::create(['name' => 'Live customer', 'department_id' => $this->unit->id, 'external_organization_id' => $org->id, 'owner_id' => $this->manager->id, 'is_active' => true]);
        $device = Device::create(['name' => 'Synthetic live engine', 'status' => 'linked', 'token_hash' => hash('sha256', str_repeat('f', 64)), 'applied_revision' => str_repeat('a', 64)]);
        $extension = Extension::create(['number' => '1001', 'label' => 'Live target', 'owner_type' => 'user', 'user_id' => $this->manager->id, 'is_active' => true]);

        return [$customer, $device, $extension];
    }

    public function test_live_customer_panel_requires_both_target_and_customer_access_and_expires(): void
    {
        [$customer,$device,$extension] = $this->liveContext();
        $body = ['configuration_revision' => str_repeat('a', 64), 'calls' => [['id' => (string) Str::uuid(), 'extension' => '1001', 'number' => '989360000001', 'state' => 'ringing']]];
        $this->postJson(route('telephony.agent.crm-calls'), $body)->assertUnauthorized();
        $this->postJson(route('telephony.agent.crm-calls'), $body, ['Authorization' => 'Bearer '.str_repeat('f', 64)])->assertOk();
        $this->actingAs($this->manager)->getJson(route('intelligence.live-calls'))->assertOk()->assertJsonPath('calls.0.customer.id', $customer->id);
        $settings = SalesSetting::find(1);
        $config = $settings->configuration;
        $config['department_id'] = $this->unit->id;
        $settings->update(['configuration' => $config]);
        $this->unit->update(['manager_id' => $this->employee->id]);
        $this->actingAs($this->employee)->getJson(route('intelligence.live-calls'))->assertOk()->assertJsonCount(0, 'calls');
        $extension->update(['user_id' => $this->employee->id]);
        $this->getJson(route('intelligence.live-calls'))->assertJsonCount(1, 'calls');
        $device->update(['status' => 'revoked']);
        $this->getJson(route('intelligence.live-calls'))->assertJsonCount(0, 'calls');
        $device->update(['status' => 'linked']);
        $this->travel(26)->seconds();
        $this->getJson(route('intelligence.live-calls'))->assertJsonCount(0, 'calls');
    }

    public function test_call_task_link_is_authorized_and_rejects_stale_replacement(): void
    {
        [$customer,$device] = $this->liveContext();
        $permission = Permission::firstOrCreate(['code' => 'tasks.update'], ['name' => 'Task update', 'module' => 'tasks']);
        $this->manager->roles()->first()->permissions()->syncWithoutDetaching([$permission->id => ['scope' => 'organization']]);
        $revision = DB::table('telephony_configuration_revisions')->insertGetId(['revision' => str_repeat('a', 64), 'manifest' => '{}', 'created_at' => now(), 'updated_at' => now()]);
        $call = CallRecord::create(['external_id' => (string) Str::uuid(), 'configuration_revision_id' => $revision, 'direction' => 'incoming', 'result' => 'answered', 'caller_number' => '989360000001', 'started_at' => now(), 'ended_at' => now(), 'duration_seconds' => 5, 'connected_seconds' => 5, 'payload_hash' => str_repeat('b', 64)]);
        $task = $this->task();
        $this->actingAs($this->manager)->getJson(route('intelligence.calls.tasks', ['call' => $call->id, 'q' => 'Source']))->assertOk()->assertJsonPath('tasks.0.id', $task->id);
        $this->post(route('intelligence.calls.link', $call->id), ['task_id' => $task->id, 'expected_task_id' => null])->assertSessionHas('success');
        $this->post(route('intelligence.calls.link', $call->id), ['task_id' => $task->id, 'expected_task_id' => null])->assertConflict();
        $this->assertSame($task->id, CrmCallLink::where('call_id', $call->id)->value('task_id'));
        $this->actingAs($this->employee)->post(route('intelligence.calls.link', $call->id), ['task_id' => $task->id, 'expected_task_id' => $task->id])->assertForbidden();
    }

    public function test_live_directory_lookup_batches_queries_instead_of_one_lookup_per_call(): void
    {
        [$customer] = $this->liveContext();
        $service = app(CrmCalls::class);
        DB::enableQueryLog();
        DB::flushQueryLog();
        $one = $service->lookupMany($this->manager, ['989360000001']);
        $baseline = count(DB::getQueryLog());
        DB::flushQueryLog();
        $numbers = ['989360000001'];
        for ($i = 0; $i < 19; $i++) {
            $numbers[] = '98912000'.str_pad((string) $i, 4, '0', STR_PAD_LEFT);
        }$many = $service->lookupMany($this->manager, $numbers);
        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();
        $this->assertSame($customer->id, $one['989360000001']->id);
        $this->assertSame($customer->id, $many['989360000001']->id);
        $this->assertLessThanOrEqual($baseline + 2, $queries, 'Directory query count must not grow with each call.');
    }

    public function test_live_workspace_and_call_task_browser_fixture(): void
    {
        [$customer,$device] = $this->liveContext();
        $dir = getenv('OFFICE_INTELLIGENCE_UI_DIR');
        $origin = getenv('OFFICE_INTELLIGENCE_UI_ORIGIN');
        if ($origin) {
            URL::forceRootUrl($origin);
        }
        $permission = Permission::firstOrCreate(['code' => 'tasks.update'], ['name' => 'Update', 'module' => 'tasks']);
        $this->manager->roles()->first()->permissions()->syncWithoutDetaching([$permission->id => ['scope' => 'organization']]);
        $task = $this->task(['title' => 'پیگیری تماس مشتری']);
        $revision = DB::table('telephony_configuration_revisions')->insertGetId(['revision' => str_repeat('a', 64), 'manifest' => '{}', 'created_at' => now(), 'updated_at' => now()]);
        CallRecord::create(['external_id' => (string) Str::uuid(), 'configuration_revision_id' => $revision, 'direction' => 'incoming', 'result' => 'answered', 'caller_number' => '989360000001', 'started_at' => now(), 'ended_at' => now(), 'duration_seconds' => 5, 'connected_seconds' => 5, 'payload_hash' => str_repeat('b', 64)]);
        app(LiveCrmCalls::class)->report($device, ['configuration_revision' => str_repeat('a', 64), 'calls' => [['id' => (string) Str::uuid(), 'extension' => '1001', 'number' => '989360000001', 'state' => 'ringing']]]);
        $this->actingAs($this->manager);
        $live = $this->get(route('intelligence.index'))->assertOk();
        $calls = $this->get(route('telephony.calls.index'))->assertOk();
        $json = $this->getJson(route('intelligence.live-calls'))->assertOk();
        if ($dir) {
            file_put_contents($dir.'/intelligence-live.html', $live->getContent());
            file_put_contents($dir.'/telephony-calls.html', $calls->getContent());
            file_put_contents($dir.'/live-calls.json', $json->getContent());
            file_put_contents($dir.'/call-tasks.json', json_encode(['tasks' => [['id' => $task->id, 'title' => $task->title]]]));
        }
    }

    public function test_task_review_deadline_uses_real_pending_state_and_stops_after_review(): void
    {
        $permission = Permission::firstOrCreate(['code' => 'tasks.review'], ['name' => 'Review', 'module' => 'tasks']);
        $this->manager->roles()->first()->permissions()->syncWithoutDetaching([$permission->id => ['scope' => 'organization']]);
        $task = $this->task(['status' => 'in_progress', 'review_status' => 'pending', 'review_requested_at' => now()->subMinutes(3)]);
        $catalog = app(SourceCatalog::class);
        $this->assertNotContains('submitted', $catalog->openStatuses('task'));
        $this->assertSame([$this->manager->id], array_map(fn ($u) => $u->id, $catalog->recipients('task', $task, 'current_approver')));
        $policy = app(SlaService::class)->save($this->manager, ['name' => 'Workflow task review', 'source_type' => 'task', 'statuses' => ['in_progress'], 'basis' => 'review_requested_at', 'duration_minutes' => 1, 'escalation_minutes' => 1, 'warning_recipient' => 'current_approver', 'escalation_recipient' => 'manager', 'department_id' => $this->unit->id, 'is_active' => true]);
        app(SlaService::class)->dispatch();
        $this->assertSame('escalated', SlaCase::where('policy_id', $policy->id)->first()->status);
        $task->update(['review_status' => 'not_started']);
        app(SlaService::class)->dispatch();
        $this->assertSame('superseded', SlaCase::where('policy_id', $policy->id)->first()->status);
        $this->assertSame([], $catalog->recipients('task', $task, 'current_approver'));
    }

    private function grantIntegrationPermission(): void
    {
        $permission = Permission::firstOrCreate(['code' => 'settings.manage'], ['name' => 'Settings', 'module' => 'settings']);
        $role = $this->manager->roles()->first();
        $role->permissions()->syncWithoutDetaching([$permission->id => ['scope' => 'organization']]);
    }

    public function test_integration_network_policy_blocks_local_and_unapproved_destinations(): void
    {
        $policy = app(EndpointPolicy::class);
        foreach (['127.0.0.1', '169.254.169.254', '::1', 'fe80::1', '::ffff:127.0.0.1', '::ffff:7f00:1', '::127.0.0.1', '10.1.2.3'] as $ip) {
            $this->assertFalse($policy->permitted($ip, false), $ip);
        }
        $this->assertTrue($policy->permitted('10.1.2.3', true));
        $this->assertFalse($policy->permitted('169.254.169.254', true));
        $this->expectException(ValidationException::class);
        $policy->inspect('https://unapproved.example/events', ['approved.example']);
    }

    private function task(array $extra = []): Task
    {
        return Task::forceCreate(array_replace(['title' => 'Source task', 'department_id' => $this->unit->id, 'created_by' => $this->manager->id, 'assignee_id' => $this->employee->id, 'status' => 'todo', 'priority' => 'normal', 'review_required' => true, 'review_status' => 'not_started', 'is_active' => true], $extra));
    }

    private function rule(string $action = 'notify', array $config = ['recipient' => 'owner']): AutomationRule
    {
        return app(AutomationRules::class)->save($this->manager, ['name' => 'Fixture automation', 'event_name' => 'task.completed', 'source_type' => 'task', 'department_id' => $this->unit->id, 'action' => $action, 'configuration' => $config, 'is_active' => true]);
    }

    public function test_reports_use_source_acl_and_tehran_day_boundaries(): void
    {
        config(['app.timezone' => 'UTC']);
        $this->task(['created_at' => '2026-12-12 21:00:00']);
        $this->task(['created_by' => $this->other->id, 'assignee_id' => $this->other->id, 'created_at' => '2026-12-12 21:00:00']);
        BusinessRequest::create(['requester_id' => $this->other->id, 'department_id' => $this->unit->id, 'kind' => 'personnel', 'title' => 'Hidden request', 'payload' => ['description' => 'private']]);
        $report = app(OperationalReports::class)->generate($this->employee, ['from' => '2026-12-13', 'to' => '2026-12-13']);
        $this->assertSame(1, $report['groups']['task']['total']);
        $this->assertSame(0, $report['groups']['request']['total']);
        $this->assertSame('2026-12-13', $report['groups']['task']['daily'][0]['day']);
        $this->assertSame(1, $report['performance']->count());
        $this->assertNull($report['resources']['low_stock']);
    }

    public function test_event_outbox_rolls_back_with_source_transaction(): void
    {
        $task = $this->task();
        DB::beginTransaction();
        $task->update(['status' => 'completed']);
        $this->assertSame(1, AutomationEvent::count());
        DB::rollBack();
        $this->assertSame(0, AutomationEvent::count());
        $this->assertSame('todo', $task->fresh()->status);
    }

    public function test_notification_rule_runs_once_and_receipts_are_idempotent(): void
    {
        $this->rule();
        $task = $this->task();
        $task->update(['status' => 'completed']);
        $this->assertSame(1, app(AutomationRunner::class)->dispatch());
        $this->assertSame(0, app(AutomationRunner::class)->dispatch());
        $this->assertSame(1, AutomationRun::count());
        $this->assertSame('completed', AutomationRun::first()->status);
        $this->assertSame(2, DB::table('reminder_deliveries')->count());
    }

    public function test_queued_rule_rechecks_current_owner_permissions(): void
    {
        $this->rule();
        $task = $this->task();
        $task->update(['status' => 'completed']);
        $this->assertSame(1, app(AutomationEvents::class)->fanout());
        $this->manager->update(['status' => 'inactive']);
        $this->assertSame(0, app(AutomationRunner::class)->dispatch());
        $this->assertSame('cancelled', AutomationRun::first()->status);
        $this->assertSame(0, DB::table('reminder_deliveries')->count());
    }

    public function test_next_task_uses_shared_template_and_creates_once(): void
    {
        $template = $this->task(['title' => 'Next task template']);
        $this->rule('create_task', ['template_task_id' => $template->id]);
        $source = $this->task();
        $source->update(['status' => 'completed']);
        $this->assertSame(1, app(AutomationRunner::class)->dispatch());
        $this->assertSame(3, Task::count());
        $this->assertSame(0, app(AutomationRunner::class)->dispatch());
        $run = AutomationRun::first();
        $this->assertSame('task', $run->output_type);
        $this->assertSame('Next task template', Task::find($run->output_id)->title);
    }

    public function test_sla_escalates_once_to_current_manager_and_resolves_completed_work(): void
    {
        $task = $this->task(['created_at' => now()->subMinutes(20)]);
        $policy = app(SlaService::class)->save($this->manager, ['name' => 'Review SLA', 'source_type' => 'task', 'statuses' => ['todo'], 'basis' => 'created_at', 'duration_minutes' => 1, 'escalation_minutes' => 1, 'warning_recipient' => 'owner', 'escalation_recipient' => 'manager', 'department_id' => $this->unit->id, 'is_active' => true]);
        $service = app(SlaService::class);
        $this->assertSame(1, $service->dispatch());
        $this->assertSame(0, $service->dispatch());
        $this->assertSame('escalated', SlaCase::first()->status);
        $this->grant($this->other, ['tasks.view' => 'organization']);
        $this->unit->update(['manager_id' => $this->other->id]);
        $this->assertSame(1, $service->dispatch());
        $this->assertSame(1, DB::table('reminder_deliveries')->where('user_id', $this->other->id)->count());
        $task->update(['status' => 'completed']);
        $this->assertSame(0, $service->dispatch());
        $this->assertSame('resolved', SlaCase::first()->status);
    }

    public function test_queued_event_does_not_run_after_source_reopens_or_moves_out_of_rule_scope(): void
    {
        $this->rule();
        $task = $this->task();
        $task->update(['status' => 'completed']);
        app(AutomationEvents::class)->fanout();
        $task->update(['status' => 'in_progress']);
        $this->assertSame(0, app(AutomationRunner::class)->dispatch());
        $this->assertSame('cancelled', AutomationRun::first()->status);
        $task->update(['status' => 'completed']);
        app(AutomationEvents::class)->fanout();
        $otherUnit = Department::create(['name' => 'Other unit', 'manager_id' => $this->other->id, 'is_active' => true]);
        $task->update(['department_id' => $otherUnit->id]);
        $this->assertSame(0, app(AutomationRunner::class)->dispatch());
        $this->assertSame(0, AutomationRun::where('status', 'completed')->count());
    }

    public function test_due_date_sla_uses_start_of_tehran_day_independently_of_storage_timezone(): void
    {
        config(['app.timezone' => 'UTC']);
        $task = $this->task(['due_date' => '2026-12-13']);
        $basis = app(SourceCatalog::class)->date('task', $task->fresh(), 'due_date');
        $this->assertSame('2026-12-12 20:30:00', $basis->format('Y-m-d H:i:s'));
    }

    public function test_csv_export_neutralizes_formulas_and_preserves_source_scope(): void
    {
        $this->task(['title' => '=HYPERLINK("https://example.invalid")']);
        $this->task(['title' => 'Hidden export title', 'created_by' => $this->other->id, 'assignee_id' => $this->other->id]);
        $from = now('Asia/Tehran')->subDay()->toDateString();
        $to = now('Asia/Tehran')->addDay()->toDateString();
        $response = $this->actingAs($this->employee)->get(route('intelligence.export', ['source' => 'task', 'from' => $from, 'to' => $to]))->assertOk();
        $csv = $response->streamedContent();
        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertStringNotContainsString('Hidden export title', $csv);
    }

    public function test_policy_pages_are_owner_scoped_and_rule_snapshots_are_not_exposed(): void
    {
        $rule = $this->rule();
        $this->actingAs($this->employee)->get(route('intelligence.rules'))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('Intelligence/Rules')->has('rules', 0));
        $this->actingAs($this->manager)->get(route('intelligence.rules'))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->has('rules', 1)->missing('rules.0.configuration.snapshot'));
        $this->get(route('intelligence.sla'))->assertOk();
        $this->get(route('intelligence.index'))->assertOk();
    }
}
