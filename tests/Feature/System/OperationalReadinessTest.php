<?php

namespace Tests\Feature\System;

use App\Core\Permissions\Models\Permission;
use App\Core\Roles\Models\Role;
use App\Models\User;
use App\Support\Operations\Readiness;
use App\Support\Operations\RecoveryDrill;
use App\Support\Operations\RuntimeHealth;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class OperationalReadinessTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        $u = User::factory()->create(['status' => 'active']);
        $role = Role::create(['name' => 'System health administrator', 'code' => 'HEALTH_ADMIN', 'is_active' => true]);
        $p = Permission::firstOrCreate(['code' => 'settings.manage'], ['name' => 'Settings', 'module' => 'settings']);
        $role->permissions()->attach($p->id, ['scope' => 'organization']);
        $u->roles()->attach($role->id);

        return $u;
    }

    public function test_inactive_existing_session_is_invalidated(): void
    {
        $u = User::factory()->create(['status' => 'active']);
        $this->actingAs($u);
        $u->update(['status' => 'inactive']);
        $this->getJson('/dashboard')->assertForbidden()->assertJsonPath('error', 'session_inactive');
        $this->assertGuest();
    }

    public function test_new_integration_secrets_never_flash_into_old_input(): void
    {
        $this->actingAs($this->admin())->from('/intelligence/integrations')->post(route('intelligence.integrations.store'), ['name' => 'Attempt preserved', 'driver' => 'webhook', 'endpoint' => 'invalid', 'bearer_token' => 'never-flash-this', 'client_secret' => 'never-flash-that'])->assertSessionHasErrors()->assertSessionHas('_old_input.name', 'Attempt preserved')->assertSessionMissing('_old_input.bearer_token')->assertSessionMissing('_old_input.client_secret');
    }

    public function test_health_is_admin_only_redacted_and_has_security_headers(): void
    {
        $this->actingAs(User::factory()->create())->getJson(route('system.health', ['format' => 'json']))->assertForbidden();
        $r = $this->actingAs($this->admin())->getJson(route('system.health', ['format' => 'json']))->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff')->assertJsonStructure(['checks', 'runtime', 'healthy']);
        $this->assertStringNotContainsString((string) config('app.key'), $r->getContent());
        $this->assertStringNotContainsString('password', $r->getContent());
    }

    public function test_runtime_telemetry_does_not_store_exception_messages(): void
    {
        $health = app(RuntimeHealth::class);
        $health->beat('scheduler');
        $health->failure('scheduler', new \RuntimeException('sensitive-body-and-password'));
        $snapshot = $health->snapshot();
        $this->assertLessThan(3, $snapshot['scheduler']['age_seconds']);
        $this->assertSame(\RuntimeException::class, $snapshot['scheduler']['last_failure']['exception_class']);
        $this->assertStringNotContainsString('sensitive-body', json_encode($snapshot));
    }

    public function test_retention_report_is_read_only_and_recovery_refuses_production(): void
    {
        $before = DB::table('users')->count();
        $report = app(Readiness::class)->retention(365);
        $this->assertSame('dry_run', $report['mode']);
        $this->assertFalse($report['destructive_execution_available']);
        $this->assertSame($before, DB::table('users')->count());
        $this->app->detectEnvironment(fn () => 'production');
        $this->expectException(\DomainException::class);
        app(RecoveryDrill::class)->run();
    }

    public function test_production_indexes_can_be_repeated_and_rolled_back_without_data_loss(): void
    {
        $u = $this->admin();
        $migration = require database_path('migrations/2026_12_13_210000_add_production_query_indexes.php');
        $migration->up();
        $this->assertTrue(Schema::hasIndex('crm_call_links', 'crm_customer_call_lookup'));
        $migration->down();
        $this->assertFalse(Schema::hasIndex('crm_call_links', 'crm_customer_call_lookup'));
        $migration->up();
        $this->assertSame($u->id, $u->fresh()->id);
    }

    public function test_recovery_command_defaults_to_dry_run(): void
    {
        $this->artisan('office:recovery-drill')->expectsOutputToContain('Dry run')->assertSuccessful();
    }
}
