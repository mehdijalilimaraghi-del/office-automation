<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Notifications;

use Illuminate\Notifications\Notification;

class TelephonyNotification extends Notification
{
    public function __construct(private int $recordId, private string $extension) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'telephony_voicemail', 'title' => 'پیام صوتی جدید',
            'message' => 'برای داخلی '.$this->extension.' پیام صوتی ثبت شده است.',
            'record_id' => $this->recordId,
            'url' => route('telephony.calls.index', ['mailbox' => 1, 'search' => $this->extension]),
        ];
    }
}
