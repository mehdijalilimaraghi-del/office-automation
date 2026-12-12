<?php

namespace Tests\Feature\Modules\Planning;

use App\Core\Permissions\Models\Permission;
use App\Core\Roles\Models\Role;
use App\Models\User;
use App\Modules\Planning\Services\MeetingService;
use App\Modules\Projects\Models\Project;
use App\Modules\Tasks\Models\Task;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class WorkspaceTest extends TestCase
{
    use RefreshDatabase;

    public function test_private_search_and_workspace_filter_other_records(): void
    {
        Notification::fake();
        $owner = User::factory()->create(['status' => 'active']);
        $other = User::factory()->create(['status' => 'active']);
        $task = Task::create(['title' => 'Private Unique Search', 'created_by' => $other->id, 'assignee_id' => $other->id, 'status' => 'todo', 'priority' => 'normal', 'review_required' => true, 'review_status' => 'not_started', 'is_active' => true]);
        Project::create(['name' => 'Private Unique Project', 'code' => 'PRIVATE-SEARCH', 'status' => 'active', 'manager_id' => $other->id, 'created_by' => $other->id, 'is_active' => true]);
        app(MeetingService::class)->save($other, ['title' => 'Private Unique Meeting', 'starts_at' => now('Asia/Tehran')->addDay()->setTime(10, 0)->format('Y-m-d\TH:i:s'), 'ends_at' => now('Asia/Tehran')->addDay()->setTime(11, 0)->format('Y-m-d\TH:i:s'), 'status' => 'scheduled', 'agenda' => [], 'participant_ids' => [], 'reminder_minutes' => 15]);
        $this->actingAs($owner)->get(route('planning.search', ['q' => 'Private Unique']))->assertOk()->assertInertia(fn (Assert $p) => $p->component('Planning/Search')->has('groups.tasks', 0)->has('groups.projects', 0)->has('groups.meetings', 0));
        $this->get(route('planning.workspace'))->assertOk()->assertInertia(fn (Assert $p) => $p->component('Planning/Workspace')->has('meetings', 0)->has('documents', 0));
        $this->get(route('planning.task-planning'))->assertOk()->assertInertia(fn (Assert $p) => $p->has('tasks', 0)->has('dependencies', 0)->has('hierarchy', 0));
    }

    public function test_real_pages_produce_synthetic_browser_evidence(): void
    {
        Notification::fake();
        $dir = getenv('OFFICE_PLANNING_UI_DIR');
        $origin = getenv('OFFICE_PLANNING_UI_ORIGIN');
        if ($origin) {
            URL::forceRootUrl($origin);
        }
        $owner = User::factory()->create(['status' => 'active', 'name' => 'مریم احمدی']);
        $guest = User::factory()->create(['status' => 'active', 'name' => 'علی رضایی']);
        $role = Role::create(['name' => 'Planning UI', 'code' => 'PLANNING_UI', 'is_active' => true]);
        foreach (['tasks.view', 'tasks.update', 'tasks.create'] as $code) {
            $p = Permission::firstOrCreate(['code' => $code], ['name' => $code, 'module' => 'tasks']);
            $role->permissions()->attach($p->id, ['scope' => 'organization']);
        }$owner->roles()->attach($role->id);
        foreach (['todo', 'observed', 'in_progress', 'completed', 'cancelled', 'cannot_continue'] as $status) {
            Task::create(['title' => 'پیگیری برنامهٔ اجرایی واحد مهندسی — '.$status, 'created_by' => $owner->id, 'assignee_id' => $owner->id, 'status' => $status, 'priority' => 'normal', 'review_required' => true, 'review_status' => 'not_started', 'is_active' => true, 'start_date' => now()->toDateString(), 'due_date' => now()->addDays(5)->toDateString()]);
        }
        $meeting = app(MeetingService::class)->save($owner, ['title' => 'بررسی برنامهٔ هفتگی و هماهنگی واحدهای سازمان', 'location' => 'اتاق جلسات طبقهٔ دوم', 'starts_at' => now('Asia/Tehran')->addDay()->setTime(10, 0)->format('Y-m-d\TH:i:s'), 'ends_at' => now('Asia/Tehran')->addDay()->setTime(11, 0)->format('Y-m-d\TH:i:s'), 'status' => 'scheduled', 'agenda' => ['بررسی مصوبات جلسهٔ قبل', 'هماهنگی برنامهٔ هفته و مسئولیت‌ها'], 'participant_ids' => [$guest->id], 'reminder_minutes' => 15]);
        $this->actingAs($owner);
        foreach (['index' => route('planning.index'), 'form' => route('planning.meetings.create'), 'show' => route('planning.meetings.show', $meeting), 'workspace' => route('planning.workspace'), 'tasks' => route('planning.task-planning'), 'search' => route('planning.search', ['q' => 'برنامه'])] as $name => $url) {
            $response = $this->get($url)->assertOk();
            if ($dir) {
                file_put_contents($dir.'/planning-'.$name.'.html', $response->getContent());
            }
        }
    }
}
