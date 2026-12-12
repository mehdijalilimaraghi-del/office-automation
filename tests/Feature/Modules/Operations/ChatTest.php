<?php

namespace Tests\Feature\Modules\Operations;

use App\Core\Departments\Models\Department;
use App\Models\User;
use App\Modules\Operations\Models\ChatChannel;
use App\Modules\Operations\Services\ChatAccess;
use App\Modules\Operations\Services\ChatNotices;
use App\Modules\Operations\Services\ChatService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class ChatTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $member;

    private User $other;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        Storage::fake('local');
        $this->owner = User::factory()->create(['status' => 'active']);
        $this->member = User::factory()->create(['status' => 'active']);
        $this->other = User::factory()->create(['status' => 'active']);
    }

    private function channel(): ChatChannel
    {
        return app(ChatService::class)->create($this->owner, ['kind' => 'group', 'title' => 'Private group', 'members' => [$this->member->id]]);
    }

    public function test_direct_pair_is_unique_and_message_body_is_encrypted_and_idempotent(): void
    {
        $s = app(ChatService::class);
        $a = $s->create($this->owner, ['kind' => 'direct', 'title' => 'Direct', 'members' => [$this->member->id]]);
        $b = $s->create($this->member, ['kind' => 'direct', 'title' => 'Other side', 'members' => [$this->owner->id]]);
        $this->assertSame($a->id, $b->id);
        $key = (string) Str::uuid();
        $m = $s->send($this->owner, $a, 'Private encrypted message', $key);
        $this->assertSame($m->id, $s->send($this->owner, $a, 'Private encrypted message', $key)->id);
        $this->assertStringNotContainsString('Private encrypted message', DB::table('chat_messages')->value('body'));
        $this->assertArrayNotHasKey('body', $m->toArray());
        $this->actingAs($this->other)->get(route('operations.chat.messages', $a))->assertNotFound();
        $this->actingAs($this->member)->get(route('operations.chat.messages', $a))->assertOk()->assertJsonPath('messages.0.body', 'Private encrypted message');
    }

    public function test_removed_and_rejoined_member_cannot_read_old_messages_or_attachments(): void
    {
        $s = app(ChatService::class);
        $c = $this->channel();
        $m = $s->send($this->owner, $c, 'Attachment', (string) Str::uuid(), UploadedFile::fake()->createWithContent('private.txt', 'Synthetic private attachment'));
        $document = $m->documents()->firstOrFail()->document;
        $this->actingAs($this->member)->get(route('documents.download', $document))->assertOk();
        $s->update($this->owner, $c, ['revision' => 1, 'title' => 'Private group', 'members' => [], 'is_archived' => false]);
        $this->get(route('documents.download', $document))->assertForbidden();
        $s->update($this->owner, $c->fresh(), ['revision' => 2, 'title' => 'Private group', 'members' => [$this->member->id], 'is_archived' => false]);
        $this->assertFalse(app(ChatAccess::class)->message($this->member, $m));
        $this->get(route('operations.chat.messages', $c))->assertOk()->assertJsonCount(0, 'messages');
        $this->get(route('documents.download', $document))->assertForbidden();
        $new = $s->send($this->owner, $c, 'New message', (string) Str::uuid());
        $this->assertTrue(app(ChatAccess::class)->message($this->member, $new));
        $this->assertSame(3, DB::table('chat_member_events')->where('user_id', $this->member->id)->count());
    }

    public function test_unit_membership_revocation_overrides_stale_channel_membership(): void
    {
        $unit = Department::create(['name' => 'Unit channel', 'is_active' => true, 'manager_id' => $this->owner->id]);
        $this->member->departments()->attach($unit->id);
        $s = app(ChatService::class);
        $c = $s->create($this->owner, ['kind' => 'group', 'title' => 'Unit', 'department_id' => $unit->id, 'members' => [$this->member->id]]);
        $this->assertNotNull(app(ChatAccess::class)->member($this->member, $c));
        $this->member->departments()->detach($unit->id);
        $this->assertNull(app(ChatAccess::class)->member($this->member, $c));
        $this->actingAs($this->member)->get(route('operations.chat.messages', $c))->assertNotFound();
    }

    public function test_archived_channel_blocks_new_messages_but_keeps_history(): void
    {
        $s = app(ChatService::class);
        $c = $this->channel();
        $s->send($this->owner, $c, 'History', (string) Str::uuid());
        $s->update($this->owner, $c, ['revision' => 1, 'title' => 'Closed', 'members' => [$this->member->id], 'is_archived' => true]);
        $this->actingAs($this->member)->postJson(route('operations.chat.send', $c), ['body' => 'Blocked', 'request_key' => (string) Str::uuid()])->assertStatus(409);
        $this->getJson(route('operations.chat.messages', $c))->assertOk()->assertJsonCount(1, 'messages');
    }

    public function test_read_receipt_and_revoked_notice_are_durable_and_private(): void
    {
        $s = app(ChatService::class);
        $c = $this->channel();
        $m = $s->send($this->owner, $c, 'Read text', (string) Str::uuid());
        $s->read($this->member, $c, $m->id);
        $this->assertSame(0, app(ChatNotices::class)->dispatch());
        $s->send($this->owner, $c, 'Unread text', (string) Str::uuid());
        $this->assertSame(1, app(ChatNotices::class)->dispatch());
        $this->assertSame(0, app(ChatNotices::class)->dispatch());
        $s->send($this->owner, $c, 'Revoked text', (string) Str::uuid());
        $s->update($this->owner, $c, ['revision' => 1, 'title' => 'Group', 'members' => [], 'is_archived' => false]);
        $this->assertSame(0, app(ChatNotices::class)->dispatch());
        $this->assertSame(2, DB::table('chat_notices')->where('status', 'skipped')->count());
    }

    public function test_reference_never_exposes_private_document_title_to_unauthorized_recipient(): void
    {
        $service = app(ChatService::class);
        $private = $this->channel();
        $m = $service->send($this->owner, $private, 'Private file', (string) Str::uuid(), UploadedFile::fake()->createWithContent('secret-reference.txt', 'Private text'));
        $doc = $m->documents()->firstOrFail()->document;
        $other = $service->create($this->owner, ['kind' => 'direct', 'title' => 'Other group', 'members' => [$this->other->id]]);
        $service->send($this->owner, $other, 'Reference only', (string) Str::uuid(), null, ['type' => 'document', 'id' => $doc->id]);
        $this->actingAs($this->other)->getJson(route('operations.chat.messages', $other))->assertOk()->assertJsonPath('messages.0.reference', null)->assertDontSee('secret-reference.txt');
        $this->actingAs($this->owner)->getJson(route('operations.chat.messages', $other))->assertOk()->assertJsonPath('messages.0.reference.title', 'secret-reference.txt');
    }
}
