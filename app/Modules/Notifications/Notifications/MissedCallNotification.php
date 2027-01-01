<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Notifications;

use Illuminate\Notifications\Notification;

final class MissedCallNotification extends Notification
{
    public function __construct(private int $recordId, private string $extension, private bool $closed = false, private ?string $callbackNumber = null) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        $message = $this->closed ? 'تماس ورودی خارج از ساعت کاری ثبت شد.' : ($this->extension === '' ? 'تماس ورودی بدون انتخاب داخلی پایان یافت.' : 'تماس با داخلی '.$this->extension.' بدون پاسخ پایان یافت.');
        if ($this->callbackNumber) {
            $message .= "\nشمارهٔ اعلام‌شده توسط تماس‌گیرنده:\n".$this->callbackNumber;
        }

        return ['type' => 'telephony_missed', 'title' => $this->closed ? 'تماس خارج از ساعت کاری' : 'تماس بی‌پاسخ',
            'message' => $message,
            'record_id' => $this->recordId, 'url' => route('telephony.calls.index', ['record_id' => $this->recordId])];
    }
}
