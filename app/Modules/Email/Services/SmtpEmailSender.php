<?php

declare(strict_types=1);

namespace App\Modules\Email\Services;

use App\Modules\Email\Contracts\EmailSender;
use App\Modules\Email\Models\EmailAccount;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Symfony\Component\Mime\Email;

final class SmtpEmailSender implements EmailSender
{
    private function transport(EmailAccount $account): EsmtpTransport
    {
        $transport = new EsmtpTransport($account->smtp_host, $account->smtp_port, $account->smtp_encryption === 'ssl');
        $transport->setAutoTls(true)->setRequireTls(true);
        $transport->setUsername($account->smtp_username ?: $account->imap_username);
        $transport->setPassword($account->smtp_password ?: $account->imap_password);
        $transport->getStream()->setTimeout(20);
        $transport->getStream()->setStreamOptions(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'allow_self_signed' => false]]);

        return $transport;
    }

    public function send(EmailAccount $account, Email $email): void
    {
        $transport = $this->transport($account);
        try {
            $transport->send($email);
        } finally {
            try {
                $transport->stop();
            } catch (\Throwable) {
            }
        }
    }

    public function test(EmailAccount $account): void
    {
        $transport = $this->transport($account);
        try {
            $transport->start();
        } finally {
            try {
                $transport->stop();
            } catch (\Throwable) {
            }
        }
    }
}
