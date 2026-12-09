<?php

declare(strict_types=1);

namespace App\Modules\Email\Services;

use App\Modules\Email\Contracts\MailboxGateway;
use App\Modules\Email\Models\EmailAccount;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Webklex\PHPIMAP\Client;
use Webklex\PHPIMAP\ClientManager;
use Webklex\PHPIMAP\Connection\Protocols\ImapProtocol;
use Webklex\PHPIMAP\Message;

final class ImapMailboxGateway implements MailboxGateway
{
    public const MAX_BYTES = 20 * 1024 * 1024;

    public function __construct(private ClientManager $manager, private ImapMutation $mutation, private EmailHtml $html) {}

    private function connected(EmailAccount $account, callable $action): mixed
    {
        $client = null;
        try {
            $client = $this->manager->make(['host' => $account->imap_host, 'port' => $account->imap_port, 'protocol' => 'imap', 'encryption' => $account->imap_encryption, 'validate_cert' => true, 'username' => $account->imap_username, 'password' => $account->imap_password, 'timeout' => 20, 'options' => ['fetch_body' => false, 'fetch_flags' => true, 'debug' => false, 'soft_fail' => false]]);
            $client->getConfig()->set('options.debug', false);
            $client->getConfig()->set('options.fetch_body', false);
            $client->getConfig()->set('options.soft_fail', false);
            $client->connect();

            return $action($client);
        } catch (ValidationException|HttpException $error) {
            throw $error;
        } catch (\Throwable) {
            throw ValidationException::withMessages(['mailbox' => 'ارتباط با سرور ایمیل انجام نشد یا نتیجهٔ عملیات تأیید نشد. صندوق را تازه‌سازی و تنظیمات اتصال را بررسی کنید.']);
        } finally {
            if ($client) {
                try {
                    $client->disconnect();
                } catch (\Throwable) {
                }
            }
        }
    }

    private function selected(Client $client, string $path, ?string $validity = null): array
    {
        $folder = $client->getFolderByPath($path);
        abort_unless($folder !== null, 404);
        $status = $client->openFolder($folder->path, true);
        $current = (string) ($status['uidvalidity'] ?? '');
        if ($current === '' || ($validity !== null && ! hash_equals($current, $validity))) {
            throw ValidationException::withMessages(['mailbox' => 'شناسه‌های پوشه تغییر کرده‌اند؛ صندوق را تازه‌سازی کنید. هیچ پیامی تغییر نکرد.']);
        }

        return [$folder, $current];
    }

    public function folders(EmailAccount $account): array
    {
        return $this->connected($account, fn (Client $client) => $client->getFolders(false)->filter(fn ($folder) => ! ($folder->no_select ?? false))->map(fn ($folder) => ['path' => $folder->full_name, 'name' => $folder->full_name])->values()->take(100)->all());
    }

    private function addresses(mixed $attribute): array
    {
        $result = [];
        foreach ($attribute?->all() ?? [] as $address) {
            if (is_object($address) && filter_var($address->mail ?? '', FILTER_VALIDATE_EMAIL)) {
                $result[] = ['address' => $address->mail, 'name' => $address->personal ?? ''];
            }
        }

        return $result;
    }

    private function summary(Message $message): array
    {
        try {
            $date = $message->getDate()->first()?->toIso8601String();
        } catch (\Throwable) {
            $date = null;
        }

        return ['uid' => (int) $message->getUid(), 'subject' => mb_substr((string) $message->getSubject(), 0, 500), 'from' => $this->addresses($message->getFrom()), 'to' => $this->addresses($message->getTo()), 'cc' => $this->addresses($message->getCc()), 'reply_to' => $this->addresses($message->getReplyTo()), 'date' => $date, 'seen' => $message->hasFlag('Seen'), 'flagged' => $message->hasFlag('Flagged'), 'message_id' => (string) $message->getMessageId()];
    }

    public function messages(EmailAccount $account, string $folder, int $page, string $search): array
    {
        return $this->connected($account, function (Client $client) use ($folder, $page, $search): array {
            [$selected, $validity] = $this->selected($client, $folder);
            $query = $selected->query()->setFetchBody(false)->setFetchOrderDesc()->leaveUnread()->whereUndeleted();
            if ($search !== '') {
                $query->whereText($search);
            }
            $messages = $query->paginate(25, $page);
            $status = $selected->status();

            return ['items' => $messages->getCollection()->map(fn (Message $mail) => $this->summary($mail))->values()->all(), 'total' => $messages->total(), 'page' => $page, 'last_page' => $messages->lastPage(), 'uidvalidity' => $validity, 'unseen' => (int) ($status['unseen'] ?? 0)];
        });
    }

    private function load(Client $client, string $folder, int $uid, string $validity): Message
    {
        [$selected] = $this->selected($client, $folder, $validity);
        $message = $selected->query()->setFetchBody(false)->leaveUnread()->getMessageByUid($uid);
        if ((int) $message->getSize() > self::MAX_BYTES) {
            throw ValidationException::withMessages(['mailbox' => 'این ایمیل از سقف ۲۰ مگابایت نمایش در سامانه بزرگ‌تر است؛ آن را در نرم‌افزار ایمیل بررسی کنید.']);
        }
        // BODY.PEEK avoids the library's fetch-then-unset Seen behavior.
        $parts = $client->getConnection()->fetch(['UID', 'BODY.PEEK[TEXT]'], [$uid])->validatedData();
        if (! isset($parts[$uid]['BODY[TEXT]'])) {
            throw new \RuntimeException('Message body unavailable');
        }
        $message->parseRawBody((string) $parts[$uid]['BODY[TEXT]']);

        return $message;
    }

    public function message(EmailAccount $account, string $folder, int $uid, string $validity): array
    {
        return $this->connected($account, function (Client $client) use ($folder, $uid, $validity): array {
            $message = $this->load($client, $folder, $uid, $validity);
            $inline = [];
            $attachments = [];
            foreach ($message->getAttachments()->values() as $index => $attachment) {
                $attachments[] = ['part' => $index, 'name' => mb_substr((string) ($attachment->name ?: 'attachment'), 0, 255), 'size' => strlen($attachment->getContent())];
                $mime = $attachment->getMimeType();
                if ($attachment->id && in_array($mime, ['image/png', 'image/jpeg', 'image/gif', 'image/webp'], true)) {
                    $inline[trim((string) $attachment->id, '<>')] = 'data:'.$mime.';base64,'.base64_encode($attachment->getContent());
                }
            }
            $text = (string) $message->getTextBody();
            $html = (string) $message->getHTMLBody();
            $view = $this->html->viewer($html !== '' ? $html : '<pre>'.e($text).'</pre>', $inline);

            return [...$this->summary($message), 'text' => $text !== '' ? $text : trim(html_entity_decode(strip_tags($html))), 'html' => $view['html'], 'links' => $view['links'], 'attachments' => $attachments];
        });
    }

    public function attachment(EmailAccount $account, string $folder, int $uid, string $validity, int $part): array
    {
        return $this->connected($account, function (Client $client) use ($folder, $uid, $validity, $part): array {
            $message = $this->load($client, $folder, $uid, $validity);
            $attachment = $message->getAttachments()->values()->get($part);
            abort_unless($attachment, 404);

            return ['name' => mb_substr((string) ($attachment->name ?: 'attachment'), 0, 255), 'content' => $attachment->getContent(), 'mime' => $attachment->getMimeType() ?: 'application/octet-stream'];
        });
    }

    public function change(EmailAccount $account, string $folder, int $uid, string $validity, string $action): void
    {
        $this->connected($account, function (Client $client) use ($account, $folder, $uid, $validity, $action): void {
            $this->selected($client, $folder, $validity);
            $protocol = $client->getConnection();
            abort_unless($protocol instanceof ImapProtocol, 422);
            if (in_array($action, ['read', 'unread', 'star', 'unstar'], true)) {
                $protocol->store([in_array($action, ['read', 'unread'], true) ? '\Seen' : '\Flagged'], $uid, null, in_array($action, ['unread', 'unstar'], true) ? '-' : '+')->validate();

                return;
            }
            if ($action === 'trash') {
                if ($folder === $account->trash_folder) {
                    throw ValidationException::withMessages(['mailbox' => 'پیام هم‌اکنون در حذف‌شده‌ها است.']);
                }
                $trash = $client->getFolderByPath($account->trash_folder);
                abort_unless($trash, 422, 'Trash folder missing');
                $this->selected($client, $folder, $validity);
                $this->mutation->delete($protocol, $uid, $trash->path);

                return;
            }
            if ($action === 'delete') {
                abort_unless($folder === $account->trash_folder, 422);
                $this->mutation->delete($protocol, $uid, null);

                return;
            }
            if ($action === 'restore') {
                abort_unless($folder === $account->trash_folder, 422);
                $this->mutation->delete($protocol, $uid, 'INBOX');

                return;
            }
            abort(422);
        });
    }

    public function forwardAttachments(EmailAccount $account, string $folder, int $uid, string $validity): array
    {
        return $this->connected($account, function (Client $client) use ($folder, $uid, $validity): array {
            $attachments = $this->load($client, $folder, $uid, $validity)->getAttachments()->values();
            if ($attachments->count() > 10) {
                throw ValidationException::withMessages(['mailbox' => 'تعداد پیوست‌ها بیش از ۱۰ فایل است؛ فایل‌های لازم را جداگانه انتخاب کنید.']);
            }

            return $attachments->map(fn ($file) => ['name' => mb_substr((string) ($file->name ?: 'attachment'), 0, 255), 'content' => $file->getContent(), 'mime' => $file->getMimeType() ?: 'application/octet-stream'])->all();
        });
    }

    public function appendSent(EmailAccount $account, string $raw, string $messageId): void
    {
        $this->connected($account, function (Client $client) use ($account, $raw, $messageId): void {
            [$folder] = $this->selected($client, $account->sent_folder);
            if ($folder->query()->setFetchBody(false)->leaveUnread()->whereMessageId($messageId)->count() > 0) {
                return;
            }
            $folder->appendMessage($raw, ['\Seen']);
        });
    }
}
