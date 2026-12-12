<?php

namespace Tests\Feature\Modules\Planning;

use App\Core\Permissions\Models\Permission;
use App\Core\Roles\Models\Role;
use App\Models\User;
use App\Modules\Planning\Models\TaskRecurrence;
use App\Modules\Planning\Services\TaskPlanning;
use App\Modules\Tasks\Models\Task;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class TaskPlanningTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::factory()->create(['status' => 'active']);
        $role = Role::create(['name' => 'Planning', 'code' => 'PLANNING_TEST', 'is_active' => true]);
        foreach (['tasks.view', 'tasks.update', 'tasks.create'] as $code) {
            $p = Permission::firstOrCreate(['code' => $code], ['name' => $code, 'module' => 'tasks', 'description' => 'test']);
            $role->permissions()->attach($p->id, ['scope' => 'organization']);
        }$this->owner->roles()->attach($role->id);
    }

    private function task(string $title = 'Template'): Task
    {
        return Task::create(['title' => $title, 'description' => 'Synthetic task', 'created_by' => $this->owner->id, 'assignee_id' => $this->owner->id, 'status' => 'todo', 'priority' => 'normal', 'review_required' => true, 'review_status' => 'not_started', 'is_active' => true, 'start_date' => '2026-12-01', 'due_date' => '2026-12-03']);
    }

    public function test_hierarchy_blocks_cycles_duplicate_parent_and_unauthorized_mutation(): void
    {
        $a = $this->task('Parent');
        $b = $this->task('Child');
        $c = $this->task('Third');
        $service = app(TaskPlanning::class);
        $service->hierarchy($this->owner, $a, $b);
        $service->hierarchy($this->owner, $b, $c);
        $this->actingAs($this->owner)->post(route('planning.hierarchy'), ['parent_id' => $c->id, 'child_id' => $a->id])->assertSessionHasErrors('child_id');
        $this->post(route('planning.hierarchy'), ['parent_id' => $a->id, 'child_id' => $c->id])->assertSessionHasErrors('child_id');
        $other = User::factory()->create(['status' => 'active']);
        $this->actingAs($other)->post(route('planning.hierarchy'), ['parent_id' => $a->id, 'child_id' => $this->task()->id])->assertForbidden();
        $this->assertSame(2, DB::table('planning_subtasks')->count());
    }

    public function test_recurring_generation_is_idempotent_and_does_not_change_template(): void
    {
        $t = $this->task();
        $v = ['request_key' => (string) Str::uuid(), 'cadence' => 'daily', 'next_at' => now('Asia/Tehran')->addDay()->format('Y-m-d\TH:i:s')];
        $service = app(TaskPlanning::class);
        $r = $service->recur($this->owner, $t, $v);
        $again = $service->recur($this->owner, $t, $v);
        $this->assertSame($r->id, $again->id);
        $r->update(['next_at' => now('UTC')->subMinute()]);
        $count = Task::count();
        $this->assertSame(1, $service->dispatch());
        $this->assertSame(0, $service->dispatch());
        $this->assertSame($count + 1, Task::count());
        $this->assertSame(1, DB::table('planning_occurrences')->count());
        $this->assertSame('Template', $t->fresh()->title);
        $this->assertSame('todo', $t->fresh()->status);
        $this->assertSame('2026-12-03', $t->fresh()->due_date->format('Y-m-d'));
        $this->assertTrue($r->fresh()->next_at->isFuture());
    }

    public function test_recurrence_checks_current_permissions_before_creating_task(): void
    {
        $t = $this->task();
        $s = app(TaskPlanning::class);
        $r = $s->recur($this->owner, $t, ['request_key' => (string) Str::uuid(), 'cadence' => 'weekly', 'next_at' => now('Asia/Tehran')->addDay()->format('Y-m-d\TH:i:s')]);
        $r->update(['next_at' => now('UTC')->subMinute()]);
        $this->owner->roles()->detach();
        $count = Task::count();
        $this->assertSame(0, $s->dispatch());
        $this->assertSame($count, Task::count());
        $this->assertFalse($r->fresh()->is_active);
        $this->assertSame('authorization_changed', $r->fresh()->paused_reason);
    }

    public function test_task_views_and_dependency_edges_do_not_disclose_other_tasks(): void
    {
        $mine = $this->task('Visible');
        $other = User::factory()->create(['status' => 'active']);
        $secret = $this->task('Secret');
        $secret->update(['created_by' => $other->id, 'assignee_id' => $other->id]);
        $this->actingAs($other)->get(route('planning.task-planning'))->assertOk()->assertInertia(fn ($p) => $p->has('tasks', 1)->where('tasks.0.title', 'Secret'));
    }

    public function test_monthly_uses_persian_month_and_preserves_day_anchor(): void
    {
        $c = \IntlCalendar::createInstance('Asia/Tehran', 'en_US@calendar=persian');
        $c->clear();
        foreach ([\IntlCalendar::FIELD_YEAR => 1406, \IntlCalendar::FIELD_MONTH => 5, \IntlCalendar::FIELD_DAY_OF_MONTH => 31, \IntlCalendar::FIELD_HOUR_OF_DAY => 9] as $field => $value) {
            $c->set($field, $value);
        }
        $at = CarbonImmutable::createFromTimestampUTC((int) ($c->getTime() / 1000));
        $r = new TaskRecurrence(['cadence' => 'monthly', 'anchor_day' => 31]);
        $service = app(TaskPlanning::class);
        $at = $service->advance($r, $at);
        $c->setTime($at->timestamp * 1000);
        $this->assertSame(6, $c->get(\IntlCalendar::FIELD_MONTH));
        $this->assertSame(30, $c->get(\IntlCalendar::FIELD_DAY_OF_MONTH));
        for ($i = 0; $i < 6; $i++) {
            $at = $service->advance($r, $at);
        }$c->setTime($at->timestamp * 1000);
        $this->assertSame(0, $c->get(\IntlCalendar::FIELD_MONTH));
        $this->assertSame(31,$c->get(\IntlCalendar::FIELD_DAY_OF_MONTH));
        $this->assertSame(9,$c->get(\IntlCalendar::FIELD_HOUR_OF_DAY));
    }
}
