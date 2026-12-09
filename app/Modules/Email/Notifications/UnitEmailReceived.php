<?php

declare(strict_types=1);

namespace App\Modules\Email\Notifications;

use Illuminate\Notifications\Notification;

final class UnitEmailReceived extends Notification
{
    public function __construct(private int $accountId, private string $name) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return ['type' => 'unit_email', 'title' => 'ایمیل جدید واحد', 'message' => 'پیام تازه‌ای در صندوق '.$this->name.' دریافت شده است.', 'url' => route('email.index', ['account' => $this->accountId])];
    }
}
