<?php

declare(strict_types=1);

namespace App\Modules\Email\Services;

use App\Models\User;
use App\Modules\Correspondence\Services\CorrespondenceBodySanitizer;
use App\Modules\Email\Contracts\EmailSender;
use App\Modules\Email\Contracts\MailboxGateway;
use App\Modules\Email\Models\EmailAccount;
use App\Modules\Email\Models\EmailDraft;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\Part\DataPart;

final class EmailDraftService
{
    public function __construct(private CorrespondenceBodySanitizer $sanitizer, private EmailSender $sender, private MailboxGateway $gateway) {}

    public function save(EmailAccount $account, User $user, array $data, array $files = [], ?EmailDraft $draft = null): EmailDraft
    {
        $createdPaths = [];
        $removedPaths = [];
        try {
            $saved = DB::transaction(function () use ($account, $user, $data, $files, $draft, &$createdPaths, &$removedPaths): EmailDraft {
                $locked = $draft ? EmailDraft::whereKey($draft->id)->lockForUpdate()->firstOrFail() : new EmailDraft(['account_id' => $account->id, 'created_by' => $user->id, 'public_id' => (string) Str::uuid(), 'message_id' => (string) Str::uuid().'@office-automation.local', 'revision' => 0]);
                abort_unless(! $draft || ((int) $locked->account_id === (int) $account->id && $locked->status === 'draft'), 409);
                if ($draft && (int) ($data['revision'] ?? 0) !== $locked->revision) {
                    throw ValidationException::withMessages(['revision' => 'پیش‌نویس توسط فرد دیگری تغییر کرده است. پیش از ویرایش، نسخهٔ تازه را باز کنید.']);
                }
                $remove = array_map('intval', $data['remove_attachment_ids'] ?? []);
                $attachments = $locked->exists ? $locked->attachments()->get() : collect();
                if ($attachments->whereIn('id', $remove)->count() !== count($remove)) {
                    throw ValidationException::withMessages(['attachments' => 'پیوست انتخاب‌شده متعلق به این پیش‌نویس نیست.']);
                }
                $kept = $attachments->whereNotIn('id', $remove);
                if ($kept->count() + count($files) > 10 || $kept->sum('size') + array_sum(array_map(fn ($file) => $file->getSize(), $files)) > 20 * 1024 * 1024) {
                    throw ValidationException::withMessages(['attachments' => 'حداکثر ۱۰ پیوست با حجم مجموع ۲۰ مگابایت قابل ثبت است.']);
                }
                $locked->fill(['subject' => $data['subject'] ?? '', 'recipients' => ['to' => array_values($data['to'] ?? []), 'cc' => array_values($data['cc'] ?? []), 'bcc' => array_values($data['bcc'] ?? [])], 'body' => $this->sanitizer->sanitizeBody((string) ($data['body'] ?? '')), 'revision' => $locked->revision + 1, 'status' => 'draft'])->save();
                foreach ($attachments->whereIn('id', $remove) as $attachment) {
                    $removedPaths[] = $attachment->path;
                    $attachment->delete();
                }
                foreach ($files as $file) {
                    $path = $file->store('email/drafts/'.$locked->public_id, 'local');
                    if (! $path) {
                        throw new \RuntimeException('Email attachment storage unavailable');
                    }
                    $createdPaths[] = $path;
                    $locked->attachments()->create(['name' => mb_substr(preg_replace('~[\x00-\x1F/\\\\]+~u', '_', $file->getClientOriginalName()) ?: 'attachment', 0, 255), 'path' => $path, 'mime' => $file->getMimeType() ?: 'application/octet-stream', 'size' => $file->getSize()]);
                }

                return $locked;
            });
        } catch (\Throwable $error) {
            foreach ($createdPaths as $path) {
                Storage::disk('local')->delete($path);
            } throw $error;
        }
        foreach ($removedPaths as $path) {
            Storage::disk('local')->delete($path);
        }

        return $saved;
    }

    public function build(EmailDraft $draft): Email
    {
        $account = $draft->account;
        $recipients = $draft->recipients;
        $email = (new Email)->from(new Address($account->address, $account->name))->subject($draft->subject)->date($draft->submitted_at ?? now());
        foreach (['to', 'cc', 'bcc'] as $kind) {
            if ($recipients[$kind] ?? []) {
                $email->{$kind}(...$recipients[$kind]);
            }
        }
        $email->getHeaders()->addIdHeader('Message-ID', $draft->message_id);
        if ($draft->in_reply_to) {
            $email->getHeaders()->addIdHeader('In-Reply-To', $draft->in_reply_to);
        }
        $index = 0;
        $body = preg_replace_callback('~src="data:(image/(?:png|jpeg|webp));base64,([A-Za-z0-9+/=]+)"~', function ($match) use ($email, $draft, &$index): string {
            $binary = base64_decode($match[2], true);
            if ($binary === false || ! @getimagesizefromstring($binary)) {
                return 'src=""';
            }
            $cid = 'image-'.($index++).'.'.$draft->public_id.'@office-automation.local';
            $part = (new DataPart($binary, 'inline-image', $match[1]))->asInline()->setContentId($cid);
            $email->addPart($part);

            return 'src="cid:'.$cid.'"';
        }, $draft->body);
        $email->html('<html lang="fa"><body dir="auto">'.$body.'</body></html>')->text(html_entity_decode(strip_tags(str_replace(['</p>', '<br>', '<br />'], "\n", $draft->body))));
        foreach ($draft->attachments as $attachment) {
            if (! Storage::disk('local')->exists($attachment->path)) {
                throw ValidationException::withMessages(['attachments' => 'یکی از فایل‌های پیوست در دسترس نیست؛ پیش‌نویس را بررسی کنید.']);
            }
            $email->attachFromPath(Storage::disk('local')->path($attachment->path), $attachment->name, $attachment->mime);
        }

        return $email;
    }

    public function submit(EmailDraft $draft, User $user, int $revision): EmailDraft
    {
        $locked = DB::transaction(function () use ($draft, $revision): EmailDraft {
            $locked = EmailDraft::whereKey($draft->id)->lockForUpdate()->firstOrFail();
            abort_unless($locked->status === 'draft' && $locked->revision === $revision, 409);
            if (empty($locked->recipients['to']) || trim($locked->subject) === '') {
                throw ValidationException::withMessages(['message' => 'گیرندهٔ اصلی و موضوع را پیش از ارسال مشخص کنید.']);
            }
            $this->build($locked)->ensureValidity();
            $locked->update(['status' => 'sending', 'submitted_at' => now(), 'error_code' => null]);

            return $locked;
        });
        // Never hold a database transaction while submitting to SMTP, and never retry an uncertain submission.
        try {
            $this->sender->send($locked->account, $this->build($locked));
        } catch (\Throwable) {
            $locked->update(['status' => 'needs_review', 'error_code' => 'smtp_unconfirmed']);

            return $locked->fresh();
        }
        $locked->update(['status' => 'sent', 'sent_at' => now(), 'error_code' => null]);
        DB::table('unit_email_activities')->insert(['account_id' => $locked->account_id, 'user_id' => $user->id, 'action' => 'send', 'reference' => hash('sha256', $locked->public_id), 'status' => 'confirmed', 'created_at' => now(), 'updated_at' => now()]);
        try {
            $this->copySent($locked);
        } catch (\Throwable) {
            $locked->update(['error_code' => 'sent_copy_failed']);
        }

        return $locked->fresh();
    }

    public function copySent(EmailDraft $draft): void
    {
        DB::transaction(function () use ($draft): void {
            $locked = EmailDraft::whereKey($draft->id)->lockForUpdate()->firstOrFail();
            abort_unless($locked->status === 'sent', 409);
            if ($locked->sent_copy_saved) {
                return;
            }
            $this->gateway->appendSent($locked->account, $this->build($locked)->toString(), $locked->message_id);
            $locked->update(['sent_copy_saved' => true, 'error_code' => null]);
        });
    }
}
