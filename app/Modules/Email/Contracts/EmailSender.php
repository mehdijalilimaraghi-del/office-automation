<?php

declare(strict_types=1);

namespace App\Modules\Email\Contracts;

use App\Modules\Email\Models\EmailAccount;
use Symfony\Component\Mime\Email;

interface EmailSender
{
    public function send(EmailAccount $account, Email $email): void;

    public function test(EmailAccount $account): void;
}
