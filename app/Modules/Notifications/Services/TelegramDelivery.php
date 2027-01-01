<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Services;

use Illuminate\Support\Facades\DB;

final class TelegramDelivery extends MessengerDelivery
{
    protected string $provider = 'telegram';
    protected string $botModel = \App\Modules\Notifications\Models\TelegramBot::class;
    protected string $linkModel = \App\Modules\Notifications\Models\TelegramLink::class;

    public function poll(): void
    {
        $bot = $this->botModel::query()->find(1);
        if (! $bot?->enabled || ! TelegramApi::usesProxy($bot->transport_config ?? [])) {
            parent::poll();
            return;
        }
        // Pairing checkpoints are independent of the worker's in-memory update queue.
        $users = DB::table('telegram_pairing_codes')->where('bot_revision', $bot->revision)
            ->where('expires_at', '>', now())->whereNotNull('mtproto_state')->limit(10)->pluck('user_id');
        foreach ($users as $userId) { $this->pollForUser((int) $userId); }
    }

    public function pollForUser(int $userId): void
    {
        $bot = $this->botModel::query()->find(1);
        if (! $bot?->enabled || ! TelegramApi::usesProxy($bot->transport_config ?? [])) {
            $this->poll();
            return;
        }
        $code = DB::table('telegram_pairing_codes')->where('user_id', $userId)
            ->where('bot_revision', $bot->revision)->where('expires_at', '>', now())->first();
        if (! $code || ! $code->mtproto_state) { return; }
        $state = TelegramUpdateState::validate(json_decode($code->mtproto_state, true));
        if ($state === null) { return; }
        try {
            $response = app(TelegramApi::class)->request($bot->token, 'getPairingUpdates', [
                'state' => $state, 'code_hash' => $code->code_hash,
            ]);
            if (! ($response['ok'] ?? false) || ! is_array($response['result'] ?? null)) {
                throw new \RuntimeException('pairing_poll_failed');
            }
            $current = $this->botModel::query()->find(1);
            if (! $current?->enabled || $current->revision !== $bot->revision
                || ($current->transport_config ?? []) !== ($bot->transport_config ?? [])) { return; }
            foreach ($response['result'] as $update) {
                if (is_array($update)) { $this->connections()->acceptUpdate($update, $bot->revision); }
            }
            $this->botModel::query()->whereKey(1)->where('revision', $bot->revision)
                ->update(['last_poll_at' => now(), 'last_error' => null]);
        } catch (\Throwable) {
            $this->botModel::query()->whereKey(1)->where('revision', $bot->revision)
                ->update(['last_error' => 'poll_failed']);
        }
    }

    public function requiresFreshCode(int $userId): bool
    {
        $bot = $this->botModel::query()->find(1);
        return $bot && TelegramApi::usesProxy($bot->transport_config ?? [])
            && DB::table('telegram_pairing_codes')->where('user_id', $userId)
                ->where('bot_revision', $bot->revision)->whereNull('mtproto_state')->exists();
    }
}
