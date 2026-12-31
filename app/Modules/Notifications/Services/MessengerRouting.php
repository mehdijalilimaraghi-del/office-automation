<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Services;

use App\Models\User;
use Illuminate\Notifications\Events\NotificationSent;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class MessengerRouting
{
    public function state(User $user): array
    {
        $bale = app(BaleConnections::class)->state($user);
        $telegram = app(TelegramConnections::class)->state($user);
        $options = [];
        if ($telegram['enabled'] && $telegram['connected']) { $options[] = 'telegram'; }
        if ($bale['enabled'] && $bale['connected']) { $options[] = 'bale'; }
        if (count($options) === 2) { $options = [...$options, 'both', 'telegram_first']; }
        $saved = DB::table('messenger_preferences')->where('user_id', $user->id)->value('mode');
        // Preserve existing Bale users until they explicitly choose another mode.
        $mode = $saved ?? (in_array('bale', $options, true) ? 'bale' : ($options[0] ?? null));
        if (in_array($mode, ['both', 'telegram_first'], true) && count($options) === 1) {
            $mode = $options[0];
        }

        return ['options' => $options, 'mode' => in_array($mode, $options, true) ? $mode : null];
    }

    public function save(User $user, string $mode): void
    {
        if (! in_array($mode, $this->state($user)['options'], true)) {
            throw ValidationException::withMessages(['mode' => 'ابتدا حساب پیام‌رسان‌های این روش را متصل کنید.']);
        }
        DB::table('messenger_preferences')->updateOrInsert(['user_id' => $user->id], ['mode' => $mode]);
    }

    public function allows(User $user, string $provider): bool
    {
        return in_array($this->state($user)['mode'], [$provider, 'both', 'telegram_first'], true);
    }

    public function enqueue(NotificationSent $event): void
    {
        if ($event->channel !== 'database' || ! $event->notifiable instanceof User || ! $event->notifiable->isActive()) { return; }
        $mode = $this->state($event->notifiable)['mode'];
        DB::transaction(function () use ($event, $mode): void {
            if (in_array($mode, ['telegram', 'both', 'telegram_first'], true)) {
                app(TelegramDelivery::class)->enqueue($event);
            }
            if (in_array($mode, ['bale', 'both', 'telegram_first'], true)) {
                app(BaleDelivery::class)->enqueue($event, $mode === 'telegram_first' ? 'waiting_telegram' : 'pending');
            }
        });
    }

    public function releaseFallbacks(): void
    {
        $waiting = DB::table('bale_deliveries')->where('status', 'waiting_telegram')->orderBy('id')->limit(100)->get();
        foreach ($waiting as $row) {
            $primary = DB::table('telegram_deliveries')->where('notification_id', $row->notification_id)->first();
            $status = $primary?->status;
            $audio = $primary?->audio_status;
            if ($status === 'sent' && in_array($audio, ['pending', 'sending'], true)) { continue; }
            $next = match (true) {
                $primary === null, $status === 'failed' => 'pending',
                $status === 'sent' && $audio === 'failed' => 'pending',
                in_array($status, ['sent', 'skipped', 'unknown'], true) => 'skipped',
                default => null,
            };
            if ($next) {
                DB::table('bale_deliveries')->where('id', $row->id)->where('status', 'waiting_telegram')
                    ->update(['status' => $next, 'updated_at' => now()]);
            }
        }
    }
}
