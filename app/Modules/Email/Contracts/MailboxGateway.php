<?php

declare(strict_types=1);

namespace App\Modules\Email\Contracts;

use App\Modules\Email\Models\EmailAccount;

interface MailboxGateway
{
    public function folders(EmailAccount $account): array;

    public function messages(EmailAccount $account, string $folder, int $page, string $search): array;

    public function message(EmailAccount $account, string $folder, int $uid, string $validity): array;

    public function attachment(EmailAccount $account, string $folder, int $uid, string $validity, int $part): array;

    public function change(EmailAccount $account, string $folder, int $uid, string $validity, string $action): void;

    public function forwardAttachments(EmailAccount $account, string $folder, int $uid, string $validity): array;

    public function appendSent(EmailAccount $account, string $raw, string $messageId): void;
}
