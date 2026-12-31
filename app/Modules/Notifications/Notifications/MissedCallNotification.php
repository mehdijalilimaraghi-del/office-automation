<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Notifications;

use Illuminate\Notifications\Notification;

final class MissedCallNotification extends Notification
{
    public function __construct(private int $recordId, private string $extension) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return ['type' => 'telephony_missed', 'title' => 'تماس بی‌پاسخ',
            'message' => $this->extension === '' ? 'تماس ورودی بدون انتخاب داخلی پایان یافت.' : 'تماس با داخلی '.$this->extension.' بدون پاسخ پایان یافت.',
            'record_id' => $this->recordId, 'url' => route('telephony.calls.index', ['record_id' => $this->recordId])];
    }
}
