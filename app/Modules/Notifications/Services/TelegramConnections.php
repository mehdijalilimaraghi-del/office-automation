<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Services;

use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class TelegramConnections extends MessengerConnections
{
    protected string $provider = 'telegram';
    protected string $botModel = \App\Modules\Notifications\Models\TelegramBot::class;
    protected string $linkModel = \App\Modules\Notifications\Models\TelegramLink::class;

    public function deleteConfiguration(): bool
    {
        $bot = $this->bot();
        if (! $bot) { return true; }
        try {
            return Cache::lock('telegram-poll', 120)->block(3, fn (): bool => app(TelegramApi::class)->removeSession($bot->token, $bot->transport_config ?? [], function () use ($bot): void {
                DB::transaction(function () use ($bot): void {
                    $current = $this->botModel::query()->lockForUpdate()->find(1);
                    if (! $current || $current->revision !== $bot->revision || ! hash_equals($current->token, $bot->token)
                        || ($current->transport_config ?? []) !== ($bot->transport_config ?? [])) {
                        throw ValidationException::withMessages(['delete_bot' => 'تنظیمات ربات هم‌زمان تغییر کرده است. صفحه را تازه‌سازی کنید.']);
                    }
                    DB::table('telegram_pairing_codes')->delete();
                    $this->linkModel::query()->delete();
                    DB::table('telegram_deliveries')->whereIn('status', ['pending', 'waiting_telegram'])
                        ->update(['status' => 'skipped', 'error_code' => 'bot_removed', 'finished_at' => now(), 'updated_at' => now()]);
                    DB::table('telegram_deliveries')->where('audio_status', 'pending')
                        ->update(['audio_status' => 'skipped', 'updated_at' => now()]);
                    $current->delete();
                });
            }));
        } catch (LockTimeoutException) {
            throw ValidationException::withMessages(['delete_bot' => 'اتصال تلگرام در حال استفاده است. کمی بعد دوباره تلاش کنید.']);
        }
    }
}
