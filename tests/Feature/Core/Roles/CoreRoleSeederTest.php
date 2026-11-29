<?php

namespace Tests\Feature\Core\Roles;

use App\Core\Permissions\Enums\PermissionScope;
use App\Core\Permissions\Models\Permission;
use App\Core\Roles\Models\Role;
use App\Models\User;
use Database\Seeders\CorePermissionSeeder;
use Database\Seeders\CoreRoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CoreRoleSeederTest extends TestCase
{
    use RefreshDatabase;

    private function withBootstrapEnvironment(string $email, \Closure $test): void
    {
        $values = [
            'OFFICE_AUTOMATION_BOOTSTRAP_ADMIN_EMAIL' => $email,
            'OFFICE_AUTOMATION_BOOTSTRAP_ADMIN_PASSWORD' => 'secret-password',
        ];
        $previous = [];
        foreach ($values as $key => $value) {
            $previous[$key] = [
                'env' => $_ENV[$key] ?? null, 'has_env' => array_key_exists($key, $_ENV),
                'server' => $_SERVER[$key] ?? null, 'has_server' => array_key_exists($key, $_SERVER),
                'process' => getenv($key),
            ];
            // Laravel may read dotenv's superglobals before the process environment.
            $_ENV[$key] = $_SERVER[$key] = $value;
            putenv($key.'='.$value);
        }
        try {
            $test();
        } finally {
            foreach ($previous as $key => $value) {
                if ($value['has_env']) {
                    $_ENV[$key] = $value['env'];
                } else {
                    unset($_ENV[$key]);
                }
                if ($value['has_server']) {
                    $_SERVER[$key] = $value['server'];
                } else {
                    unset($_SERVER[$key]);
                }
                putenv($value['process'] === false ? $key : $key.'='.$value['process']);
            }
        }
    }

    public function test_system_admin_role_is_seeded_with_all_active_permissions(): void
    {
        $this->seed(CorePermissionSeeder::class);
        $this->seed(CoreRoleSeeder::class);

        $role = Role::query()->where('code', 'SYSTEM_ADMIN')->firstOrFail();

        $activePermissionsCount = Permission::query()->where('is_active', true)->count();

        $this->assertTrue($role->is_system);
        $this->assertTrue($role->is_active);
        $this->assertSame($activePermissionsCount, $role->permissions()->count());
        $this->assertSame(
            $activePermissionsCount,
            $role->permissions()->wherePivot('scope', PermissionScope::Organization->value)->count()
        );
    }

    public function test_bootstrap_email_assigns_system_admin_role_to_active_user(): void
    {
        $user = User::factory()->create(['email' => 'admin@example.test', 'status' => 'active']);
        config(['app.name' => 'Office Automation']);
        $this->withBootstrapEnvironment('admin@example.test', function () use ($user): void {
            $this->seed(CorePermissionSeeder::class);
            $this->seed(CoreRoleSeeder::class);
            $user->refresh();

            $this->assertTrue($user->hasRole('SYSTEM_ADMIN'));
            $this->assertTrue($user->hasPermission('tasks.view'));
        });
    }

    public function test_bootstrap_does_not_assign_role_to_inactive_user(): void
    {
        $user = User::factory()->inactive()->create(['email' => 'inactive@example.test']);
        $this->withBootstrapEnvironment('inactive@example.test', function () use ($user): void {
            $this->seed(CorePermissionSeeder::class);
            $this->seed(CoreRoleSeeder::class);
            $this->assertFalse($user->fresh()->hasRole('SYSTEM_ADMIN'));
        });
    }
}
