<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Email;

use App\Core\Departments\Models\Department;
use App\Core\Permissions\Models\Permission;
use App\Core\Roles\Models\Role;
use App\Models\User;
use App\Modules\Email\Contracts\EmailSender;
use App\Modules\Email\Contracts\MailboxGateway;
use App\Modules\Email\Models\EmailAccount;
use App\Modules\Email\Models\EmailDraft;
use App\Modules\Email\Notifications\UnitEmailReceived;
use App\Modules\Email\Services\EmailHtml;
use Database\Seeders\CorePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Symfony\Component\Mime\Email;
use Tests\TestCase;

final class FakeMailbox implements MailboxGateway
{
    public array $changes = [];

    public int $copies = 0;

    public bool $failCopy = false;

    public string $validity = '321';

    public array $items = [];

    public function folders(EmailAccount $account): array
    {
        return [['path' => 'INBOX', 'name' => 'INBOX'], ['path' => 'Sent', 'name' => 'Sent'], ['path' => 'Trash', 'name' => 'Trash']];
    }

    public function messages(EmailAccount $account, string $folder, int $page, string $search): array
    {
        return ['items' => $this->items, 'total' => count($this->items), 'page' => $page, 'last_page' => 1, 'uidvalidity' => $this->validity, 'unseen' => 0];
    }

    public function message(EmailAccount $account, string $folder, int $uid, string $validity): array
    {
        return ['uid' => $uid, 'subject' => 'Original message', 'from' => [['name' => 'Sender', 'address' => 'sender@example.test']], 'to' => [['name' => 'Unit', 'address' => $account->address], ['name' => 'Other', 'address' => 'other@example.test']], 'cc' => [], 'reply_to' => [], 'date' => now()->toIso8601String(), 'seen' => false, 'flagged' => false, 'message_id' => 'original@example.test', 'text' => 'Original body', 'html' => app(EmailHtml::class)->viewer('<p>Original body</p>')['html'], 'links' => [], 'attachments' => [['part' => 0, 'name' => 'report.txt', 'size' => 12]]];
    }

    public function attachment(EmailAccount $account, string $folder, int $uid, string $validity, int $part): array
    {
        return ['name' => 'report.txt', 'mime' => 'text/plain', 'content' => 'private-file'];
    }

    public function change(EmailAccount $account, string $folder, int $uid, string $validity, string $action): void
    {
        if ($validity !== $this->validity) {
            throw ValidationException::withMessages(['mailbox' => 'stale folder']);
        }
        $this->changes[] = [$account->id, $folder, $uid, $validity, $action];
    }

    public function forwardAttachments(EmailAccount $account, string $folder, int $uid, string $validity): array
    {
        return [$this->attachment($account, $folder, $uid, $validity, 0)];
    }

    public function appendSent(EmailAccount $account, string $raw, string $messageId): void
    {
        if ($this->failCopy) {
            throw new \RuntimeException('private-secret');
        } $this->copies++;
    }
}
final class FakeSender implements EmailSender
{
    public array $sent = [];

    public bool $fail = false;

    public int $tests = 0;

    public function send(EmailAccount $account, Email $email): void
    {
        $this->sent[] = $email;
        if ($this->fail) {
            throw new \RuntimeException('private-secret');
        }
    }

    public function test(EmailAccount $account): void
    {
        $this->tests++;
    }
}
class UnitEmailTest extends TestCase
{
    use RefreshDatabase;

    private FakeMailbox $gateway;

    private FakeSender $sender;

    private User $manager;

    private Department $unit;

    private EmailAccount $account;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CorePermissionSeeder::class);
        Storage::fake('local');
        if (getenv('OFFICE_EMAIL_UI_ORIGIN')) {
            URL::forceRootUrl(getenv('OFFICE_EMAIL_UI_ORIGIN'));
        }
        $this->gateway = new FakeMailbox;
        $this->sender = new FakeSender;
        $this->app->instance(MailboxGateway::class, $this->gateway);
        $this->app->instance(EmailSender::class, $this->sender);
        $this->manager = User::factory()->create(['status' => 'active']);
        $this->unit = Department::create(['name' => 'Finance', 'manager_id' => $this->manager->id, 'is_active' => true]);
        $this->account = EmailAccount::create($this->accountData());
    }

    private function accountData(): array
    {
        return ['department_id' => $this->unit->id, 'name' => 'Finance', 'address' => 'finance@example.test', 'imap_host' => 'mail.example.test', 'imap_port' => 993, 'imap_encryption' => 'ssl', 'imap_username' => 'finance@example.test', 'imap_password' => 'private-incoming-secret', 'smtp_host' => 'mail.example.test', 'smtp_port' => 587, 'smtp_encryption' => 'tls', 'smtp_username' => null, 'smtp_password' => null, 'sent_folder' => 'Sent', 'trash_folder' => 'Trash', 'is_active' => true];
    }

    private function admin(): User
    {
        $user = User::factory()->create(['status' => 'active']);
        $role = Role::create(['name' => 'Email admin', 'code' => Str::random(12), 'is_active' => true]);
        $role->permissions()->attach(Permission::where('code', 'settings.manage')->firstOrFail()->id, ['scope' => 'organization']);
        $user->roles()->attach($role);

        return $user;
    }

    private function draft(array $extra = []): EmailDraft
    {
        $this->actingAs($this->manager)->post(route('email.drafts.store', $this->account), [...['subject' => 'Test', 'body' => '<p>Persian نامه</p>', 'to' => 'recipient@example.test', 'cc' => 'copy@example.test', 'bcc' => 'hidden@example.test'], ...$extra])->assertRedirect()->assertSessionHasNoErrors();

        return EmailDraft::latest('id')->firstOrFail();
    }

    private function captureUi(string $name, $response): void
    {
        $directory = getenv('OFFICE_EMAIL_UI_DIR');
        if (! $directory) {
            return;
        }
        file_put_contents($directory.DIRECTORY_SEPARATOR.$name.'.html', $response->getContent());
    }

    public function test_manager_and_active_unit_delegate_can_read_but_admin_configuration_does_not_grant_content_access(): void
    {
        $outsider = User::factory()->create(['status' => 'active']);
        $delegate = User::factory()->create(['status' => 'active']);
        $this->unit->members()->attach($delegate);
        $index = $this->actingAs($this->manager)->get(route('email.index'));
        $this->captureUi('index', $index);
        $index->assertOk()->assertInertia(fn (Assert $page) => $page->component('Email/Index')->has('accounts', 1)->missing('accounts.0.imap_password')->missing('accounts.0.imap_host'));
        $message = $this->get(route('email.message', ['account' => $this->account, 'uid' => 77, 'folder' => 'INBOX', 'uidvalidity' => '321']))->assertOk();
        $this->captureUi('message', $message);
        $draft = $this->draft();
        $this->captureUi('compose', $this->get(route('email.drafts.edit', $draft))->assertOk());
        $this->captureUi('delegates', $this->get(route('email.settings'))->assertOk());
        $this->put(route('email.delegates', $this->unit), ['user_ids' => [$delegate->id]])->assertSessionHasNoErrors();
        $this->actingAs($delegate)->getJson(route('email.messages', $this->account).'?folder=INBOX')->assertOk();
        $this->actingAs($outsider)->getJson(route('email.messages', $this->account).'?folder=INBOX')->assertForbidden();
        $admin = $this->admin();
        $settings = $this->actingAs($admin)->get(route('email.settings'));
        $this->captureUi('settings', $settings);
        $settings->assertOk()->assertInertia(fn (Assert $page) => $page->has('accounts', 1)->where('accounts.0.has_imap_password', true)->missing('accounts.0.imap_password')->missing('accounts.0.smtp_password'));
        $this->getJson(route('email.messages', $this->account).'?folder=INBOX')->assertForbidden();
        $this->actingAs($this->manager)->put(route('email.delegates', $this->unit), ['user_ids' => []])->assertSessionHasNoErrors();
        $this->actingAs($delegate)->getJson(route('email.messages', $this->account).'?folder=INBOX')->assertForbidden();
    }

    public function test_manager_cannot_assign_outsiders_or_change_another_units_delegates(): void
    {
        $outsider = User::factory()->create(['status' => 'active']);
        $this->actingAs($this->manager)->put(route('email.delegates', $this->unit), ['user_ids' => [$outsider->id]])->assertSessionHasErrors('user_ids');
        $other = Department::create(['name' => 'Other', 'is_active' => true]);
        $this->put(route('email.delegates', $other), ['user_ids' => []])->assertForbidden();
        $this->assertDatabaseCount('unit_email_delegates', 0);
    }

    public function test_deactivated_user_unit_or_account_loses_access(): void
    {
        $url = route('email.messages', $this->account).'?folder=INBOX';
        $this->manager->update(['status' => 'inactive']);
        $this->actingAs($this->manager)->getJson($url)->assertForbidden();
        $this->manager->update(['status' => 'active']);
        $this->actingAs($this->manager); // Reactivation does not restore an invalidated session.
        $this->unit->update(['is_active' => false]);
        $this->getJson($url)->assertForbidden();
        $this->unit->update(['is_active' => true]);
        $this->account->update(['is_active' => false]);
        $this->getJson($url)->assertForbidden();
    }

    public function test_account_credentials_are_encrypted_hidden_preserved_and_not_flashed(): void
    {
        $this->assertNotSame('private-incoming-secret', DB::table('unit_email_accounts')->value('imap_password'));
        $this->assertSame('private-incoming-secret', $this->account->fresh()->imap_password);
        $admin = $this->admin();
        $data = [...$this->accountData(), 'use_imap_credentials' => true, 'imap_password' => ''];
        $this->actingAs($admin)->put(route('email.accounts.update', $this->account), $data)->assertSessionHasNoErrors();
        $this->assertSame('private-incoming-secret', $this->account->fresh()->imap_password);
        $data['address'] = 'invalid';
        $data['imap_password'] = 'do-not-flash';
        $data['smtp_password'] = 'also-private';
        $this->put(route('email.accounts.update', $this->account), $data)->assertSessionHasErrors('address')->assertSessionMissing('_old_input.imap_password')->assertSessionMissing('_old_input.smtp_password');
        $this->actingAs($this->manager)->put(route('email.accounts.update', $this->account), $data)->assertForbidden();
    }

    public function test_connection_test_authenticates_without_sending(): void
    {
        $this->actingAs($this->admin())->postJson(route('email.accounts.test', $this->account))->assertOk()->assertJsonCount(3, 'folders');
        $this->assertSame(1, $this->sender->tests);
        $this->assertCount(0, $this->sender->sent);
    }

    public function test_remote_delete_requires_confirmation_and_stale_folder_never_mutates(): void
    {
        $url = route('email.change', ['account' => $this->account, 'uid' => 77]);
        $this->actingAs($this->manager)->postJson($url, ['folder' => 'Trash', 'uidvalidity' => '321', 'action' => 'delete'])->assertUnprocessable();
        $this->postJson($url, ['folder' => 'Trash', 'uidvalidity' => '999', 'action' => 'delete', 'confirmed' => true])->assertUnprocessable();
        $this->assertCount(0, $this->gateway->changes);
        $this->postJson($url, ['folder' => 'Trash', 'uidvalidity' => '321', 'action' => 'delete', 'confirmed' => true])->assertOk();
        $this->assertSame([$this->account->id, 'Trash', 77, '321', 'delete'], $this->gateway->changes[0]);
        $this->assertDatabaseHas('unit_email_activities', ['account_id' => $this->account->id, 'action' => 'delete', 'status' => 'confirmed']);
        $this->postJson($url, ['folder' => 'INBOX', 'uidvalidity' => '321', 'action' => 'read'])->assertOk();
    }

    public function test_draft_save_keeps_files_private_and_rejects_stale_edits(): void
    {
        $draft = $this->draft(['attachments' => [UploadedFile::fake()->createWithContent('report.txt', 'private-attachment')], 'body' => '<p onclick="bad()">Hello</p><script>bad()</script>']);
        $this->assertSame('draft', $draft->status);
        $this->assertStringNotContainsString('onclick', $draft->body);
        $this->assertStringNotContainsString('<script', $draft->body);
        $attachment = $draft->attachments()->firstOrFail();
        Storage::disk('local')->assertExists($attachment->path);
        $this->get(route('email.drafts.edit', $draft))->assertOk()->assertInertia(fn (Assert $page) => $page->missing('draft.attachments.0.path'));
        $payload = ['subject' => 'Changed', 'body' => '<p>Changed</p>', 'to' => ['recipient@example.test'], 'cc' => [], 'bcc' => [], 'revision' => 9];
        $this->put(route('email.drafts.update', $draft), $payload)->assertSessionHasErrors('revision');
        $this->assertSame('Test', $draft->fresh()->subject);
        $other = User::factory()->create(['status' => 'active']);
        $this->actingAs($other)->get(route('email.drafts.attachment', ['draft' => $draft, 'attachment' => $attachment]))->assertForbidden();
        $this->assertCount(0, $this->sender->sent);
    }

    public function test_send_has_real_recipients_bcc_cid_images_and_is_not_replayed(): void
    {
        $png = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZkAAAAASUVORK5CYII=';
        $draft = $this->draft(['body' => '<p>Hello</p><img src="data:image/png;base64,'.$png.'">', 'attachments' => [UploadedFile::fake()->createWithContent('report.txt', 'private')]]);
        $url = route('email.drafts.send', $draft);
        $this->post($url, ['revision' => $draft->revision, 'confirmed' => true])->assertSessionHas('success');
        $this->assertSame('sent', $draft->fresh()->status);
        $this->assertTrue($draft->fresh()->sent_copy_saved);
        $this->assertCount(1, $this->sender->sent);
        $mail = $this->sender->sent[0];
        $this->assertSame('finance@example.test', $mail->getFrom()[0]->getAddress());
        $this->assertSame('hidden@example.test', $mail->getBcc()[0]->getAddress());
        $this->assertStringContainsString('cid:image-', $mail->getHtmlBody());
        $this->assertCount(2, $mail->getAttachments());
        $this->post($url, ['revision' => $draft->revision, 'confirmed' => true])->assertConflict();
        $this->assertCount(1, $this->sender->sent);
    }

    public function test_smtp_uncertainty_stays_durable_and_is_never_automatically_retried(): void
    {
        $draft = $this->draft();
        $this->sender->fail = true;
        $url = route('email.drafts.send', $draft);
        $this->post($url, ['revision' => $draft->revision, 'confirmed' => true])->assertSessionHas('error');
        $this->assertSame('needs_review', $draft->fresh()->status);
        $this->assertSame('smtp_unconfirmed', $draft->fresh()->error_code);
        $this->post($url, ['revision' => $draft->revision, 'confirmed' => true])->assertConflict();
        $this->assertCount(1, $this->sender->sent);
    }

    public function test_sent_copy_failure_can_be_repaired_without_resending(): void
    {
        $draft = $this->draft();
        $this->gateway->failCopy = true;
        $this->post(route('email.drafts.send', $draft), ['revision' => $draft->revision, 'confirmed' => true])->assertSessionHas('success');
        $this->assertSame('sent', $draft->fresh()->status);
        $this->assertFalse($draft->fresh()->sent_copy_saved);
        $this->gateway->failCopy = false;
        $this->post(route('email.drafts.sent-copy', $draft))->assertSessionHas('success');
        $this->assertTrue($draft->fresh()->sent_copy_saved);
        $this->assertCount(1, $this->sender->sent);
    }

    public function test_reply_all_excludes_own_account_and_forward_keeps_attachments(): void
    {
        $url = route('email.reply', ['account' => $this->account, 'uid' => 77]);
        $this->actingAs($this->manager)->post($url, ['folder' => 'INBOX', 'uidvalidity' => '321', 'mode' => 'reply_all'])->assertRedirect();
        $draft = EmailDraft::latest('id')->firstOrFail();
        $this->assertSame(['sender@example.test'], $draft->recipients['to']);
        $this->assertSame(['other@example.test'], $draft->recipients['cc']);
        $this->assertSame('original@example.test', $draft->in_reply_to);
        $this->post($url, ['folder' => 'INBOX', 'uidvalidity' => '321', 'mode' => 'forward'])->assertRedirect();
        $forward = EmailDraft::latest('id')->firstOrFail();
        $this->assertSame([], $forward->recipients['to']);
        $this->assertSame('report.txt', $forward->attachments()->firstOrFail()->name);
        $this->assertCount(0, $this->sender->sent);
    }

    public function test_background_check_notifies_only_authorized_members_and_never_repeats_a_baseline(): void
    {
        Notification::fake();
        $delegate = User::factory()->create(['status' => 'active']);
        $outsider = User::factory()->create(['status' => 'active']);
        $this->unit->members()->attach($delegate);
        $this->actingAs($this->manager)->put(route('email.delegates', $this->unit), ['user_ids' => [$delegate->id]])->assertSessionHasNoErrors();
        $this->gateway->items = [['uid' => 1]];
        $this->artisan('email:check')->assertExitCode(0);
        Notification::assertNothingSent();
        $this->gateway->items = [['uid' => 2]];
        $this->artisan('email:check')->assertExitCode(0);
        Notification::assertSentTo($this->manager, UnitEmailReceived::class);
        Notification::assertSentTo($delegate, UnitEmailReceived::class);
        Notification::assertNotSentTo($outsider, UnitEmailReceived::class);
        $this->artisan('email:check')->assertExitCode(0);
        Notification::assertSentToTimes($delegate, UnitEmailReceived::class, 1);
        $this->assertCount(0, $this->sender->sent);
        $this->assertCount(0, $this->gateway->changes);
    }

    public function test_received_html_cannot_run_scripts_load_trackers_or_navigate_the_frame(): void
    {
        $view = app(EmailHtml::class)->viewer('<script>alert(1)</script><meta http-equiv="refresh" content="0;url=https://evil.test"><img src="https://tracker.test/pixel"><p onclick="bad()">Hi</p><a href="javascript:bad()">bad</a><a href="https://example.test">safe link</a>');
        $this->assertStringNotContainsString('<script', $view['html']);
        $this->assertStringNotContainsString('onclick', $view['html']);
        $this->assertStringNotContainsString('tracker.test', $view['html']);
        $this->assertStringNotContainsString('evil.test', $view['html']);
        $this->assertStringNotContainsString('href=', $view['html']);
        $this->assertCount(1, $view['links']);
        $this->assertSame('https://example.test', $view['links'][0]['url']);
    }
}
