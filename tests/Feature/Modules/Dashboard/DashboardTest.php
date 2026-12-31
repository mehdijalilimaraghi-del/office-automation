<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Dashboard;

use App\Models\User;
use App\Core\Roles\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_reuses_admin_checks_only_within_each_request(): void
    {
        $user = User::factory()->create(['status' => 'active']);
        $role = Role::create(['name' => 'System admin', 'code' => 'SYSTEM_ADMIN', 'is_active' => true, 'is_system' => true]);
        $user->roles()->attach($role);
        $checks = 0;
        DB::listen(function ($query) use (&$checks): void {
            if (str_contains($query->sql, 'roles') && in_array('SYSTEM_ADMIN', $query->bindings, true)) {
                $checks++;
            }
        });

        $this->actingAs($user)->get('/dashboard')->assertOk();
        $this->assertLessThanOrEqual(2, $checks, 'Admin checks should be reused on the dashboard.');

        $role->update(['is_active' => false]);
        $before = $checks;
        $this->get('/dashboard')->assertOk();
        $this->assertGreaterThan($before, $checks, 'A new request must recheck role status.');
    }

    public function test_guest_root_redirects_to_login_instead_of_showing_a_separate_landing_page(): void
    {
        $this->get('/')->assertRedirect(route('login'));
    }

    public function test_authenticated_root_redirects_to_dashboard(): void
    {
        $user = User::factory()->create(['status' => 'active']);

        $this->actingAs($user)->get('/')->assertRedirect(route('dashboard'));
    }

    public function test_authenticated_user_can_open_dashboard_with_personal_unit_and_follow_up_data(): void
    {
        $user = User::factory()->create(['status' => 'active']);

        $this->actingAs($user)
            ->get('/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboard')
                ->has('stats')
                ->where('canViewTeam', false)
                ->where('stats.my_tasks', 0)
                ->where('stats.my_today_tasks', 0)
                ->where('stats.my_overdue_tasks', 0)
                ->where('stats.team_active_tasks', 0)
                ->has('trend', 366)
                ->where('trend.365.date', now()->toDateString())
                ->where('trend.365.created', 0)
                ->where('trend.365.completed', 0)
                ->where('personalTasks', [])
                ->where('teamTasks', [])
                ->where('nextActivities', [])
                ->where('upcomingReminders', [])
                ->where('recentComments', [])
                ->where('projectsOverview', [])
                ->where('sectionsOverview', []));
    }
}
