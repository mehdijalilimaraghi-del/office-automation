<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Notifications;

use Illuminate\Notifications\Notification;

class FaxNotification extends Notification
{
    public function __construct(private int $faxId, private int $pages) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return ['type' => 'telephony_fax', 'title' => 'فکس جدید برای دبیرخانه',
            'message' => 'فکس '.$this->pages.' صفحه‌ای دریافت شده است.', 'fax_id' => $this->faxId,
            'url' => route('telephony.faxes.show', $this->faxId)];
    }
}
