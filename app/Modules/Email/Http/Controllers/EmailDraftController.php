<?php

declare(strict_types=1);

namespace App\Modules\Email\Http\Controllers;

use App\Modules\Email\Contracts\MailboxGateway;
use App\Modules\Email\Models\EmailAccount;
use App\Modules\Email\Models\EmailAttachment;
use App\Modules\Email\Models\EmailDraft;
use App\Modules\Email\Services\EmailAccess;
use App\Modules\Email\Services\EmailDraftService;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

final class EmailDraftController
{
    private function validated(Request $request): array
    {
        foreach (['to', 'cc', 'bcc'] as $key) {
            if (is_string($request->input($key))) {
                $request->merge([$key => preg_split('/[,;\s،]+/u', trim($request->input($key)), -1, PREG_SPLIT_NO_EMPTY)]);
            }
        }

        return $request->validate(['subject' => ['nullable', 'string', 'max:255', 'not_regex:/[\r\n]/'], 'body' => ['nullable', 'string', 'max:500000'], 'to' => ['present', 'array', 'max:50'], 'cc' => ['present', 'array', 'max:50'], 'bcc' => ['present', 'array', 'max:50'], 'to.*' => ['email:rfc', 'max:254'], 'cc.*' => ['email:rfc', 'max:254'], 'bcc.*' => ['email:rfc', 'max:254'], 'revision' => ['nullable', 'integer', 'min:1'], 'attachments' => ['nullable', 'array', 'max:10'], 'attachments.*' => ['file', 'max:20480'], 'remove_attachment_ids' => ['nullable', 'array', 'max:10'], 'remove_attachment_ids.*' => ['integer', 'distinct']]);
    }

    public function index(Request $request, EmailAccount $account, EmailAccess $access)
    {
        abort_unless($access->mailbox($request->user(), $account), 403);

        return response()->json(EmailDraft::where('account_id', $account->id)->orderByDesc('id')->paginate(25, ['id', 'subject', 'status', 'revision', 'updated_at', 'sent_at', 'error_code', 'sent_copy_saved']))->header('Cache-Control', 'private, no-store');
    }

    public function create(Request $request, EmailAccount $account, EmailAccess $access)
    {
        abort_unless($access->mailbox($request->user(), $account), 403);

        return Inertia::render('Email/Compose', ['account' => MailboxController::accountData($account), 'draft' => null]);
    }

    public function store(Request $request, EmailAccount $account, EmailAccess $access, EmailDraftService $service)
    {
        abort_unless($access->mailbox($request->user(), $account), 403);
        $draft = $service->save($account, $request->user(), $this->validated($request), $request->file('attachments', []));

        return redirect()->route('email.drafts.edit', $draft)->with('success', 'پیش‌نویس در سامانه ذخیره شد؛ هنوز ایمیلی ارسال نشده است.');
    }

    public function edit(Request $request, EmailDraft $draft, EmailAccess $access)
    {
        abort_unless($access->mailbox($request->user(), $draft->account), 403);

        return Inertia::render('Email/Compose', ['account' => MailboxController::accountData($draft->account), 'draft' => [...$draft->only(['id', 'subject', 'body', 'recipients', 'status', 'revision', 'error_code', 'sent_copy_saved', 'sent_at']), 'attachments' => $draft->attachments->map(fn ($file) => $file->only(['id', 'name', 'size']))]])->toResponse($request)->header('Cache-Control', 'private, no-store');
    }

    public function update(Request $request, EmailDraft $draft, EmailAccess $access, EmailDraftService $service)
    {
        abort_unless($access->mailbox($request->user(), $draft->account), 403);
        $service->save($draft->account, $request->user(), $this->validated($request), $request->file('attachments', []), $draft);

        return back()->with('success', 'پیش‌نویس در سامانه ذخیره شد.');
    }

    public function send(Request $request, EmailDraft $draft, EmailAccess $access, EmailDraftService $service)
    {
        abort_unless($access->mailbox($request->user(), $draft->account), 403);
        $data = $request->validate(['revision' => ['required', 'integer', 'min:1'], 'confirmed' => ['accepted']]);
        $result = $service->submit($draft, $request->user(), $data['revision']);

        return back()->with($result->status === 'sent' ? 'success' : 'error', $result->status === 'sent' ? ($result->sent_copy_saved ? 'ایمیل به سرور ارسال تحویل و نسخهٔ آن در ارسالی ذخیره شد.' : 'ایمیل به سرور ارسال تحویل شد؛ ذخیره نسخه در ارسالی تأیید نشد. دوباره ارسال نکنید.') : 'نتیجهٔ ارسال مشخص نیست؛ برای جلوگیری از ارسال تکراری، ارسال مجدد خودکار انجام نمی‌شود. صندوق ارسالی سرور را بررسی کنید.');
    }

    public function copySent(Request $request, EmailDraft $draft, EmailAccess $access, EmailDraftService $service)
    {
        abort_unless($access->mailbox($request->user(), $draft->account), 403);
        $service->copySent($draft);

        return back()->with('success', 'نسخهٔ پیام در ارسالی سرور تأیید شد؛ ایمیل دوباره ارسال نشد.');
    }

    public function destroy(Request $request, EmailDraft $draft, EmailAccess $access)
    {
        abort_unless($access->mailbox($request->user(), $draft->account), 403);
        $request->validate(['confirmed' => ['accepted']]);
        $paths = DB::transaction(function () use ($draft): array {
            $locked = EmailDraft::whereKey($draft->id)->lockForUpdate()->firstOrFail();
            abort_unless($locked->status === 'draft', 409);
            $paths = $locked->attachments()->pluck('path')->all();
            $locked->attachments()->delete();
            $locked->delete();

            return $paths;
        });
        foreach ($paths as $path) {
            Storage::disk('local')->delete($path);
        }

        return redirect()->route('email.index', ['account' => $draft->account_id])->with('success', 'پیش‌نویس سامانه حذف شد.');
    }

    public function attachment(Request $request, EmailDraft $draft, EmailAttachment $attachment, EmailAccess $access)
    {
        abort_unless($attachment->draft_id === $draft->id, 404);
        abort_unless($access->mailbox($request->user(), $draft->account), 403);

        return Storage::disk('local')->download($attachment->path, preg_replace('~[\x00-\x1F/\\\\]+~u', '_', $attachment->name), ['Content-Type' => 'application/octet-stream', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function reply(Request $request, EmailAccount $account, int $uid, EmailAccess $access, MailboxGateway $gateway, EmailDraftService $service)
    {
        abort_unless($uid > 0 && $uid <= 4294967295, 404);
        abort_unless($access->mailbox($request->user(), $account), 403);
        $data = MailboxController::selection($request);
        $mode = $request->validate(['mode' => ['required', Rule::in(['reply', 'reply_all', 'forward'])]])['mode'];
        $message = $gateway->message($account, $data['folder'], $uid, $data['uidvalidity']);
        $to = array_column($message['reply_to'] ?: $message['from'], 'address');
        $cc = [];
        if ($mode === 'reply_all') {
            $cc = array_column([...$message['to'], ...$message['cc']], 'address');
        }
        if ($mode === 'forward') {
            $to = [];
        }
        $own = strtolower($account->address);
        $to = array_values(array_unique(array_filter($to, fn ($address) => strtolower($address) !== $own)));
        $cc = array_values(array_unique(array_filter($cc, fn ($address) => strtolower($address) !== $own && ! in_array($address, $to, true))));
        $body = '<p><br></p><p>'.nl2br(e($account->signature ?? '')).'</p><blockquote><p>'.e($message['subject']).'</p><p>'.nl2br(e(mb_substr($message['text'], 0, 80000))).'</p></blockquote>';
        $temporary = [];
        $files = [];
        try {
            if ($mode === 'forward') {
                foreach ($gateway->forwardAttachments($account, $data['folder'], $uid, $data['uidvalidity']) as $file) {
                    $path = tempnam(sys_get_temp_dir(), 'email-forward-');
                    if ($path === false) {
                        throw new \RuntimeException('Temporary email storage unavailable');
                    }
                    $temporary[] = $path;
                    if (file_put_contents($path, $file['content']) !== strlen($file['content'])) {
                        throw new \RuntimeException('Temporary email storage write failed');
                    }
                    $files[] = new UploadedFile($path, $file['name'], $file['mime'], null, true);
                }
            }
            $draft = $service->save($account, $request->user(), ['subject' => mb_substr(($mode === 'forward' ? 'Fwd: ' : 'Re: ').$message['subject'], 0, 255), 'body' => $body, 'to' => $to, 'cc' => $cc, 'bcc' => []], $files);
        } finally {
            foreach ($temporary as $path) {
                if (is_file($path)) {
                    unlink($path);
                }
            }
        }
        if ($mode !== 'forward' && preg_match('/\A[^<>\s]{1,250}@[^<>\s]{1,250}\z/', trim($message['message_id'], '<>'))) {
            $draft->update(['in_reply_to' => trim($message['message_id'], '<>')]);
        }

        return redirect()->route('email.drafts.edit', $draft)->with('success', 'پیش‌نویس آماده شد؛ گیرنده و پیوست‌ها را بررسی کنید.');
    }
}
