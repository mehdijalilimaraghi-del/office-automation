<?php

namespace Tests\Feature\Core\Roles;

use App\Core\Permissions\Enums\PermissionScope;
use App\Core\Permissions\Models\Permission;
use App\Core\Roles\Models\Role;
use App\Models\User;
use Database\Seeders\CorePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Core\Concerns\InteractsWithPermissions;
use Tests\TestCase;

class RolePermissionControllerTest extends TestCase
{
    use RefreshDatabase;
    use InteractsWithPermissions;

    public function test_authenticated_user_can_view_role_permissions(): void
    {
        $user = User::factory()->create();

        $this->grantPermissions($user, [
            'roles.manage_permissions',
        ]);

        $role = Role::create([
            'name' => 'Manager',
            'code' => 'MANAGER',
            'description' => null,
            'is_active' => true,
            'is_system' => false,
        ]);

        $response = $this
            ->actingAs($user)
            ->get(route('roles.permissions.edit', $role));

        $response->assertSuccessful();
    }

    public function test_authenticated_user_can_sync_role_permissions(): void
    {
        $user = User::factory()->create();

        $this->grantPermissions($user, [
            'roles.manage_permissions',
        ]);

        $role = Role::create([
            'name' => 'Manager',
            'code' => 'MANAGER',
            'description' => null,
            'is_active' => true,
            'is_system' => false,
        ]);

        $permission = Permission::create([
            'name' => 'مشاهده کاربران',
            'code' => 'users.view',
            'description' => null,
            'is_active' => true,
            'is_system' => false,
        ]);

        $response = $this
            ->actingAs($user)
            ->put(
                route('roles.permissions.update', $role),
                [
                    'permissions' => [
                        [
                            'permission_id' => $permission->id,
                            'scope' => PermissionScope::Organization->value,
                        ],
                    ],
                ]
            );

        $response
            ->assertRedirect(route('roles.permissions.edit', $role))
            ->assertSessionHas(
                'success',
                'مجوزهای نقش با موفقیت به‌روزرسانی شد.'
            );

        $assignedPermission = $role->fresh()
            ->permissions()
            ->whereKey($permission->id)
            ->first();

        $this->assertNotNull($assignedPermission);
        $this->assertSame(
            PermissionScope::Organization->value,
            $assignedPermission->pivot->scope
        );
    }

    public function test_permission_sync_rolls_back_if_audit_fails(): void
    {
        $role = Role::create(['name' => 'نقش آزمایشی', 'code' => 'ROLLBACK_ROLE', 'is_active' => true, 'is_system' => false]);
        $first = Permission::create(['name' => 'مشاهده', 'code' => 'external_parties.view', 'is_active' => true]);
        $second = Permission::create(['name' => 'ویرایش', 'code' => 'external_parties.edit', 'is_active' => true]);
        $role->permissions()->attach($first->id, ['scope' => 'organization']);
        $audit = \Mockery::mock(\App\Core\Audit\Contracts\AuditServiceInterface::class);
        $audit->shouldReceive('record')->once()->andThrow(new \RuntimeException('audit failed'));
        $action = new \App\Core\Roles\Actions\SyncRolePermissionsAction($audit);

        try {
            $action->execute($role, [['permission_id' => $second->id, 'scope' => 'organization']]);
            $this->fail('Expected audit failure.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('audit failed', $exception->getMessage());
        }

        $this->assertSame([$first->id], $role->fresh()->permissions()->pluck('permissions.id')->all());
    }

    public function test_external_party_permissions_survive_save_and_permission_page_reload(): void
    {
        $user = User::factory()->create();
        $this->grantPermissions($user, ['roles.manage_permissions']);

        $role = Role::create([
            'name' => 'External directory manager',
            'code' => 'EXTERNAL_DIRECTORY_MANAGER',
            'description' => null,
            'is_active' => true,
            'is_system' => false,
        ]);

        $permissions = collect(['external_parties.create', 'external_parties.edit'])
            ->map(fn (string $code) => Permission::create([
                'name' => $code,
                'code' => $code,
                'description' => null,
                'is_active' => true,
                'is_system' => true,
            ]));

        $this->actingAs($user)
            ->put(route('roles.permissions.update', $role), [
                'permissions' => $permissions->map(fn (Permission $permission) => [
                    'permission_id' => $permission->id,
                    'scope' => PermissionScope::Organization->value,
                ])->all(),
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->actingAs($user)
            ->get(route('roles.permissions.edit', $role))
            ->assertInertia(fn ($page) => $page->where('role.permissions', fn ($assigned) => collect($assigned)->pluck('code')->sort()->values()->all() === $permissions->pluck('code')->sort()->values()->all()));
    }

    public function test_every_active_catalog_permission_round_trips_through_role_editor(): void
    {
        $this->seed(CorePermissionSeeder::class);

        $user = User::factory()->create();
        $this->grantPermissions($user, ['roles.manage_permissions']);
        $role = Role::create([
            'name' => 'نقش جامع مجوزها',
            'code' => 'ALL_PERMISSION_EDITOR',
            'description' => null,
            'is_active' => true,
            'is_system' => false,
        ]);
        $permissions = Permission::query()->where('is_active', true)->orderBy('id')->get();

        $this->actingAs($user)
            ->put(route('roles.permissions.update', $role), [
                'permissions' => $permissions->map(fn (Permission $permission) => [
                    'permission_id' => $permission->id,
                    'scope' => PermissionScope::defaultForPermission($permission->code)->value,
                ])->all(),
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame(
            $permissions->pluck('id')->sort()->values()->all(),
            $role->fresh()->permissions()->pluck('permissions.id')->sort()->values()->all(),
        );

        $this->actingAs($user)
            ->get(route('roles.permissions.edit', $role))
            ->assertInertia(fn ($page) => $page
                ->where('role.permissions', fn ($assigned) => collect($assigned)->pluck('id')->sort()->values()->all() === $permissions->pluck('id')->sort()->values()->all())
                ->where('permissions', fn ($catalog) => collect($catalog)->where('is_active', true)->count() === $permissions->count()));
    }

    public function test_non_scope_aware_permission_rejects_non_organization_scope(): void
    {
        $user = User::factory()->create();

        $this->grantPermissions($user, [
            'roles.manage_permissions',
        ]);

        $role = Role::create([
            'name' => 'Manager',
            'code' => 'MANAGER',
            'description' => null,
            'is_active' => true,
            'is_system' => false,
        ]);

        $permission = Permission::create([
            'name' => 'مشاهده کاربران',
            'code' => 'users.view',
            'description' => null,
            'is_active' => true,
            'is_system' => false,
        ]);

        $this->actingAs($user)
            ->put(
                route('roles.permissions.update', $role),
                [
                    'permissions' => [
                        [
                            'permission_id' => $permission->id,
                            'scope' => PermissionScope::Department->value,
                        ],
                    ],
                ]
            )
            ->assertSessionHasErrors('permissions.0.scope');

        $this->assertDatabaseMissing('permission_role', [
            'role_id' => $role->id,
            'permission_id' => $permission->id,
        ]);
    }


    public function test_operational_permission_can_be_granted_through_an_application_role(): void
    {
        $user = User::factory()->create();
        $this->grantPermissions($user, ['roles.manage_permissions']);

        $role = Role::create([
            'name' => 'نقش تکمیلی',
            'code' => 'SUPPLEMENTAL_ACCESS',
            'description' => null,
            'is_active' => true,
            'is_system' => false,
        ]);

        $permission = Permission::query()->firstOrCreate(
            ['code' => 'tasks.view'],
            [
                'name' => 'مشاهده دستورکارها',
                'description' => null,
                'is_active' => true,
                'is_system' => true,
            ]
        );

        $this->actingAs($user)
            ->put(route('roles.permissions.update', $role), [
                'permissions' => [[
                    'permission_id' => $permission->id,
                    'scope' => PermissionScope::Organization->value,
                ]],
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $granted = $role->fresh()->permissions()->whereKey($permission->id)->first();
        $this->assertNotNull($granted);
        $this->assertSame(PermissionScope::Organization->value, $granted->pivot->scope);
    }

    public function test_project_permission_accepts_a_project_scope(): void
    {
        $user = User::factory()->create();

        $this->grantPermissions($user, [
            'roles.manage_permissions',
        ]);

        $role = Role::create([
            'name' => 'Project Manager',
            'code' => 'PROJECT_MANAGER',
            'description' => null,
            'is_active' => true,
            'is_system' => false,
        ]);

        $permission = Permission::create([
            'name' => 'مجوز پروژه Scope Test',
            'code' => 'projects.scope_test',
            'description' => null,
            'is_active' => true,
            'is_system' => false,
        ]);

        $this->actingAs($user)
            ->put(
                route('roles.permissions.update', $role),
                [
                    'permissions' => [
                        [
                            'permission_id' => $permission->id,
                            'scope' => PermissionScope::Project->value,
                        ],
                    ],
                ]
            )
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame(
            PermissionScope::Project->value,
            $role->fresh()->permissions()->firstOrFail()->pivot->scope
        );
    }

    public function test_authenticated_user_can_replace_role_permissions(): void
    {
        $user = User::factory()->create();

        $this->grantPermissions($user, [
            'roles.manage_permissions',
        ]);

        $role = Role::create([
            'name' => 'Manager',
            'code' => 'MANAGER',
            'description' => null,
            'is_active' => true,
            'is_system' => false,
        ]);

        $firstPermission = Permission::create([
            'name' => 'مشاهده کاربران',
            'code' => 'users.view',
            'description' => null,
            'is_active' => true,
            'is_system' => false,
        ]);

        $secondPermission = Permission::create([
            'name' => 'ایجاد کاربر',
            'code' => 'users.create',
            'description' => null,
            'is_active' => true,
            'is_system' => false,
        ]);

        $role->permissions()->attach($firstPermission->id);

        $response = $this
            ->actingAs($user)
            ->put(
                route('roles.permissions.update', $role),
                [
                    'permissions' => [
                        [
                            'permission_id' => $secondPermission->id,
                            'scope' => PermissionScope::Organization->value,
                        ],
                    ],
                ]
            );

        $response->assertRedirect();

        $role = $role->fresh();

        $this->assertFalse(
            $role->permissions()
                ->whereKey($firstPermission->id)
                ->exists()
        );

        $this->assertTrue(
            $role->permissions()
                ->whereKey($secondPermission->id)
                ->exists()
        );
    }

    public function test_authenticated_user_can_remove_all_role_permissions(): void
    {
        $user = User::factory()->create();

        $this->grantPermissions($user, [
            'roles.manage_permissions',
        ]);

        $role = Role::create([
            'name' => 'Manager',
            'code' => 'MANAGER',
            'description' => null,
            'is_active' => true,
            'is_system' => false,
        ]);

        $permission = Permission::create([
            'name' => 'مشاهده کاربران',
            'code' => 'users.view',
            'description' => null,
            'is_active' => true,
            'is_system' => false,
        ]);

        $role->permissions()->attach($permission->id);

        $response = $this
            ->actingAs($user)
            ->put(
                route('roles.permissions.update', $role),
                [
                    'permissions' => [],
                ]
            );

        $response->assertRedirect();

        $this->assertCount(
            0,
            $role->fresh()->permissions
        );
    }

    public function test_system_role_permissions_cannot_be_changed(): void
    {
        $user = User::factory()->create();

        $this->grantPermissions($user, [
            'roles.manage_permissions',
        ]);

        $role = Role::create([
            'name' => 'System Administrator',
            'code' => 'SYSTEM_ADMIN',
            'description' => null,
            'is_active' => true,
            'is_system' => true,
        ]);

        $permission = Permission::create([
            'name' => 'مشاهده کاربران',
            'code' => 'users.view',
            'description' => null,
            'is_active' => true,
            'is_system' => false,
        ]);

        $response = $this
            ->actingAs($user)
            ->put(
                route('roles.permissions.update', $role),
                [
                    'permissions' => [
                        [
                            'permission_id' => $permission->id,
                            'scope' => PermissionScope::Organization->value,
                        ],
                    ],
                ]
            );

        $response->assertForbidden();

        $this->assertCount(
            0,
            $role->fresh()->permissions
        );
    }

    public function test_guest_cannot_update_role_permissions(): void
    {
        $role = Role::create([
            'name' => 'Manager',
            'code' => 'MANAGER',
            'description' => null,
            'is_active' => true,
            'is_system' => false,
        ]);

        $response = $this->put(
            route('roles.permissions.update', $role),
            [
                'permissions' => [],
            ]
        );

        $response->assertRedirect(route('login'));
    }
}
