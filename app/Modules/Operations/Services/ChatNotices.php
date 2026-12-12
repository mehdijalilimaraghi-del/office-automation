<?php

namespace App\Modules\Operations\Services;

use App\Models\User;
use App\Modules\Notifications\Services\ReminderDeliveryService;
use App\Modules\Operations\Models\ChatMessage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class ChatNotices
{
    public function dispatch(): int
    {
        if (! Schema::hasTable('chat_notices')) {
            return 0;
        }
        $sent = 0;
        foreach (DB::table('chat_notices')->where('status', 'pending')->orderBy('id')->limit(100)->get() as $item) {
            $sent += DB::transaction(function () use ($item) {
                $notice = DB::table('chat_notices')->where('id', $item->id)->lockForUpdate()->first();
                if (! $notice || $notice->status !== 'pending') {
                    return 0;
                }
                $message = ChatMessage::with('channel')->find($notice->message_id);
                $user = User::find($notice->recipient_id);
                $member = $message && $user ? app(ChatAccess::class)->member($user, $message->channel) : null;
                if (! $message || ! $user || ! $member || $message->id <= $member->visible_after_id || $message->id <= $member->last_read_id) {
                    DB::table('chat_notices')->where('id', $notice->id)->update(['status' => 'skipped']);

                    return 0;
                }
                $delivered = app(ReminderDeliveryService::class)->sendOnce($user, 'chat-message:'.$message->id, ['type' => 'chat_message', 'title' => 'پیام جدید در گفت‌وگوی داخلی', 'message' => 'برای مشاهدهٔ پیام، گفت‌وگو را باز کنید.', 'url' => route('operations.chat.show', $message->channel_id, false)]);
                DB::table('chat_notices')->where('id', $notice->id)->update(['status' => 'sent', 'sent_at' => now()]);

                return (int) $delivered;
            });
        }

        return $sent;
    }
}
