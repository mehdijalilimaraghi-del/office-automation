<?php

namespace App\Modules\Sales\Notifications;

use Illuminate\Notifications\Notification;

class SalesApprovalRequested extends Notification
{
    public function __construct(private int $documentId, private string $subject) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return ['type' => 'sales_approval', 'title' => 'درخواست تأیید سند فروش', 'message' => $this->subject, 'url' => route('sales.documents.show', $this->documentId)];
    }
}
