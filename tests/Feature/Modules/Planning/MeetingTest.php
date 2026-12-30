<?php

namespace Tests\Feature\Modules\Planning;

use App\Models\User;
use App\Modules\Planning\Models\Meeting;
use App\Modules\Planning\Services\CalendarExport;
use App\Modules\Planning\Services\MeetingReminders;
use App\Modules\Planning\Services\MeetingService;
use App\Modules\Tasks\Models\Task;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class MeetingTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $guest;

    private User $other;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->owner = User::factory()->create(['status' => 'active']);
        $this->guest = User::factory()->create(['status' => 'active']);
        $this->other = User::factory()->create(['status' => 'active']);
    }

    private function input(array $extra = []): array
    {
        return array_replace(['title' => 'Private planning meeting', 'location' => 'Room 1', 'starts_at' => now('Asia/Tehran')->addDays(2)->setTime(10, 0)->format('Y-m-d\TH:i:s'), 'ends_at' => now('Asia/Tehran')->addDays(2)->setTime(11, 0)->format('Y-m-d\TH:i:s'), 'status' => 'scheduled', 'agenda' => ['First topic', 'Second topic'], 'participant_ids' => [$this->guest->id], 'reminder_minutes' => 15, 'revision' => 1], $extra);
    }

    private function meeting(array $extra = []): Meeting
    {
        return app(MeetingService::class)->save($this->owner, $this->input($extra));
    }

    public function test_private_meeting_and_calendar_are_not_disclosed_to_other_users(): void
    {
        $m = $this->meeting();
        $this->actingAs($this->guest)->get(route('planning.meetings.show', $m))->assertOk()->assertInertia(fn (Assert $p) => $p->component('Planning/Show')->where('canManage', false)->where('meeting.title', 'Private planning meeting'));
        $this->actingAs($this->other)->get(route('planning.meetings.show', $m))->assertNotFound();
        $this->get(route('planning.index'))->assertOk()->assertInertia(fn (Assert $p) => $p->has('meetings.data', 0));
        $day = $m->starts_at->copy()->setTimezone('Asia/Tehran')->format('Y-m-d');
        $calendar = route('planning.calendar', ['from' => $day, 'to' => $day]);
        $this->get($calendar)->assertOk()->assertDontSee('Private planning meeting');
        $this->actingAs($this->guest)->get($calendar)->assertOk()->assertSee('Private planning meeting')->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_draft_is_private_even_to_invited_user_and_inactive_user_cannot_enter(): void
    {
        $m = $this->meeting(['status' => 'draft']);
        $this->actingAs($this->guest)->get(route('planning.meetings.show', $m))->assertNotFound();
        $this->guest->update(['status' => 'inactive']);
        $this->actingAs($this->guest->fresh())->get(route('planning.index'))->assertForbidden();
    }

    public function test_http_save_rejects_bad_times_and_guest_mutation_and_saves_valid_meeting(): void
    {
        $this->actingAs($this->owner)->post(route('planning.meetings.store'), $this->input(['ends_at' => $this->input()['starts_at']]))->assertSessionHasErrors('ends_at');
        $this->post(route('planning.meetings.store'), $this->input())->assertRedirect();
        $m = Meeting::firstOrFail();
        $this->actingAs($this->guest)->put(route('planning.meetings.update', $m), $this->input())->assertForbidden();
        $this->actingAs($this->owner)->put(route('planning.meetings.update', $m), $this->input(['revision' => 999]))->assertConflict();
    }

    public function test_rsvp_reschedule_reset_and_removed_invitee_loses_all_access(): void
    {
        $m = $this->meeting();
        $this->actingAs($this->guest)->post(route('planning.meetings.respond', $m), ['response' => 'accepted', 'revision' => 1])->assertRedirect();
        $this->assertSame('accepted', $m->participants()->first()->response);
        $data = $this->input(['starts_at' => now('Asia/Tehran')->addDays(3)->setTime(10, 0)->format('Y-m-d\TH:i:s'), 'ends_at' => now('Asia/Tehran')->addDays(3)->setTime(11, 0)->format('Y-m-d\TH:i:s')]);
        app(MeetingService::class)->save($this->owner, $data, $m);
        $this->assertSame('pending', $m->participants()->first()->response);
        $this->post(route('planning.meetings.respond', $m), ['response' => 'accepted', 'revision' => 1])->assertConflict();
        app(MeetingService::class)->save($this->owner, array_replace($data, ['revision' => 2, 'participant_ids' => []]), $m->fresh());
        $this->get(route('planning.meetings.show', $m))->assertNotFound();
        $this->get(route('planning.calendar'))->assertDontSee($m->title);
    }

    public function test_reminders_are_idempotent_and_declined_and_cancelled_meetings_do_not_notify(): void
    {
        $m = $this->meeting();
        $m->update(['starts_at' => now('UTC')->addMinutes(10), 'ends_at' => now('UTC')->addMinutes(50)]);
        $this->assertSame(2, app(MeetingReminders::class)->dispatch());
        $this->assertSame(0, app(MeetingReminders::class)->dispatch());
        $m->increment('revision');
        $m->participants()->update(['response' => 'declined']);
        $this->assertSame(1, app(MeetingReminders::class)->dispatch());
        $m->update(['status' => 'cancelled', 'revision' => 3]);
        $this->assertSame(0, app(MeetingReminders::class)->dispatch());
    }

    public function test_minutes_are_immutable_versions_and_participant_cannot_publish(): void
    {
        $m = $this->meeting();
        $m->update(['starts_at' => now('UTC')->subHour(), 'ends_at' => now('UTC')->addHour()]);
        $this->actingAs($this->guest)->post(route('planning.meetings.minutes', $m), ['revision' => 1, 'content' => 'Unauthorized'])->assertForbidden();
        $this->actingAs($this->owner)->post(route('planning.meetings.minutes', $m), ['revision' => 1, 'content' => 'First published version'])->assertRedirect();
        $this->post(route('planning.meetings.minutes', $m), ['revision' => 2, 'content' => 'Second published version'])->assertRedirect();
        $this->assertSame(['First published version', 'Second published version'], $m->minutes()->orderBy('version')->pluck('content')->all());
    }

    public function test_nonorganizer_cannot_cancel_and_cancellation_keeps_history(): void
    {
        $m = $this->meeting();
        $data = ['revision' => 1, 'status' => 'cancelled', 'reason' => 'Conflict'];
        $this->actingAs($this->guest)->post(route('planning.meetings.transition', $m), $data)->assertForbidden();
        $this->actingAs($this->owner)->post(route('planning.meetings.transition', $m), $data)->assertRedirect();
        $this->assertSame('cancelled', $m->fresh()->status);
        $this->assertSame(1, $m->participants()->count());
        $this->put(route('planning.meetings.update', $m), $this->input(['revision' => 2]))->assertConflict();
    }

    public function test_timezone_is_explicit_and_ics_escapes_injection_and_folds_utf8_lines(): void
    {
        $old = config('app.timezone');
        config(['app.timezone' => 'Asia/Tehran']);
        try {
            $m = $this->meeting(['title' => str_repeat('جلسهٔ خصوصی ', 20)."\r\nBEGIN:VEVENT", 'starts_at' => '2030-01-02T10:00:00', 'ends_at' => '2030-01-02T11:00:00']);
            $this->assertSame('2030-01-02 06:30:00', CarbonImmutable::parse(DB::table('planning_meetings')->where('id', $m->id)->value('starts_at'), 'UTC')->format('Y-m-d H:i:s'));
            $this->assertSame('2030-01-02T06:30:00.000000Z', $m->fresh()->toArray()['starts_at']);
            $ics = app(CalendarExport::class)->render([$m->fresh()]);
            $this->assertStringContainsString('DTSTART:20300102T063000Z', $ics);
            $this->assertSame(1, substr_count($ics, "\r\nBEGIN:VEVENT\r\n"));
            foreach (explode("\r\n", $ics) as $line) {
                $this->assertLessThanOrEqual(75, strlen($line));
                $this->assertTrue(mb_check_encoding($line, 'UTF-8'));
            }
        } finally {
            config(['app.timezone' => $old]);
        }
    }

    public function test_task_search_and_links_keep_task_authorization_and_no_permission_escalation(): void
    {
        $m = $this->meeting();
        $t = Task::create(['title' => 'Secret other task', 'status' => 'todo', 'priority' => 'normal', 'created_by' => $this->other->id, 'assignee_id' => $this->other->id, 'review_required' => false, 'review_status' => 'not_required', 'is_active' => true]);
        $this->actingAs($this->owner)->getJson(route('planning.tasks', ['q' => 'Secret']))->assertOk()->assertExactJson([]);
        $this->post(route('planning.meetings.tasks', $m), ['revision' => 1, 'request_key' => (string) Str::uuid(), 'task_id' => $t->id])->assertForbidden();
        $this->assertSame(0, $m->taskLinks()->count());
    }

    public function test_empty_migration_roundtrip_preserves_users_and_populated_rollback_refuses(): void
    {
        $migration = require database_path('migrations/2026_12_13_090000_create_planning_meetings.php');
        $migration->down();
        $migration->up();
        $this->assertDatabaseHas('users',['id' => $this->owner->id]);
        $this->meeting();
        $this->expectException(\RuntimeException::class);
        $migration->down();
    }
}
