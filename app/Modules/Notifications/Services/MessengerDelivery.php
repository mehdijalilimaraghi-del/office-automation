<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Services;

use App\Models\User;
use App\Modules\Notifications\Models\BaleBot;
use App\Modules\Notifications\Models\BaleLink;
use App\Modules\Telephony\Models\CallRecord;
use App\Modules\Telephony\Services\TelephonyAccessService;
use Illuminate\Notifications\Events\NotificationSent;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

abstract class MessengerDelivery
{
    protected string $provider = 'bale';
    protected string $botModel = BaleBot::class;
    protected string $linkModel = BaleLink::class;

    protected function api(): BaleApi|TelegramApi
    {
        return app($this->provider === 'bale' ? BaleApi::class : TelegramApi::class);
    }

    protected function connections(): MessengerConnections
    {
        return app($this->provider === 'bale' ? BaleConnections::class : TelegramConnections::class);
    }

    public function category(array $data): string
    {
        $type = (string) ($data['type'] ?? '');
        if (in_array($type, ['telephony_missed', 'telephony_voicemail'], true)) {
            return 'calls';
        }

        return str_contains($type, 'reminder') ? 'reminders' : 'notifications';
    }

    public function enqueue(NotificationSent $event, string $status = 'pending'): void
    {
        if ($event->channel !== 'database' || ! $event->notifiable instanceof User
            || ! $event->response instanceof DatabaseNotification || ! $event->notifiable->isActive()) {
            return;
        }
        $bot = $this->botModel::query()->find(1);
        if (! $bot?->enabled) {
            return;
        }
        $link = $this->linkModel::query()->where('user_id', $event->notifiable->id)->where('bot_revision', $bot->revision)->first();
        $category = $this->category($event->response->data);
        if (! $link || ! $link->{$category}) {
            return;
        }
        DB::table($this->provider.'_deliveries')->insert([
            'user_id' => $event->notifiable->id, 'link_id' => $link->id, 'notification_id' => $event->response->id,
            'status' => $status, 'attempts' => 0, 'available_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function poll(): void
    {
        Cache::lock($this->provider.'-poll', 60)->get(function (): void {
            $bot = $this->botModel::query()->find(1);
            if (! $bot?->enabled) {
                return;
            }
            try {
                $api = $this->api();
                $webhook = $api->request($bot->token, 'getWebhookInfo');
                if (! $webhook['ok'] || ! empty($webhook['result']['url'])) {
                    throw new RuntimeException('webhook_conflict');
                }
                $response = $api->request($bot->token, 'getUpdates', ['offset' => $bot->update_offset, 'limit' => 100, 'timeout' => 0]);
                if (! $response['ok'] || ! is_array($response['result'])) {
                    throw new RuntimeException('poll_rejected');
                }
                $updates = collect($response['result'])->filter(fn ($u) => is_array($u) && isset($u['update_id']) && is_numeric($u['update_id']))
                    ->sortBy('update_id');
                foreach ($updates as $update) {
                    $id = (int) $update['update_id'];
                    if ($id < $bot->update_offset) {
                        continue;
                    }
                    $this->connections()->acceptUpdate($update, $bot->revision);
                    $changed = $this->updatePollState($bot, ['update_offset' => $id + 1]);
                    if (! $changed) {
                        return;
                    }
                    $bot->update_offset = $id + 1;
                }
                $this->updatePollState($bot, ['last_poll_at' => now(), 'last_error' => null]);
            } catch (\Throwable $error) {
                // Do not persist transport messages, which may contain credentials.
                $code = in_array($error->getMessage(), ['webhook_conflict', 'poll_rejected'], true) ? $error->getMessage() : 'poll_failed';
                $this->updatePollState($bot, ['last_error' => $code]);
            }
        });
    }

    private function updatePollState(\Illuminate\Database\Eloquent\Model $observed, array $values): bool
    {
        return DB::transaction(function () use ($observed, $values): bool {
            $current = $this->botModel::query()->lockForUpdate()->find(1);
            if (! $current?->enabled || $current->revision !== $observed->revision
                || ($this->provider === 'telegram' && $current->transport_config !== $observed->transport_config)) {
                return false;
            }
            return $current->fill($values)->save();
        });
    }

    public function dispatch(): void
    {
        // An interrupted send may already have reached the provider. Never automatically repeat it.
        DB::table($this->provider.'_deliveries')->where('status', 'sending')->where('started_at', '<', now()->subMinutes(5))
            ->update(['status' => 'unknown', 'error_code' => 'delivery_unconfirmed', 'finished_at' => now(), 'updated_at' => now()]);
        DB::table($this->provider.'_deliveries')->where('audio_status', 'sending')->where('audio_started_at', '<', now()->subMinutes(5))
            ->update(['audio_status' => 'unknown', 'updated_at' => now()]);
        if ($this->provider === 'bale') { app(MessengerRouting::class)->releaseFallbacks(); }
        $ids = DB::table($this->provider.'_deliveries')->where('status', 'pending')->where('available_at', '<=', now())
            ->orderBy('id')->limit(10)->pluck('id');
        foreach ($ids as $id) {
            $claimed = DB::table($this->provider.'_deliveries')->where('id', $id)->where('status', 'pending')
                ->update(['status' => 'sending', 'started_at' => now(), 'updated_at' => now()]);
            if ($claimed) {
                $this->deliver((int) $id);
            }
        }
        $audioIds = DB::table($this->provider.'_deliveries')->where('audio_status', 'pending')->where('audio_available_at', '<=', now())
            ->orderBy('id')->limit(5)->pluck('id');
        foreach ($audioIds as $id) {
            $claimed = DB::table($this->provider.'_deliveries')->where('id', $id)->where('audio_status', 'pending')
                ->update(['audio_status' => 'sending', 'audio_started_at' => now(), 'updated_at' => now()]);
            if ($claimed) {
                $this->deliverAudio((int) $id);
            }
        }
    }

    private function deliver(int $id): void
    {
        $row = DB::table($this->provider.'_deliveries')->where('id', $id)->first();
        $bot = $this->botModel::query()->find(1);
        $link = $this->linkModel::query()->whereKey($row->link_id)->where('user_id', $row->user_id)->first();
        $user = User::query()->find($row->user_id);
        $notice = $user?->isActive() ? $user->notifications()->whereKey($row->notification_id)->first() : null;
        if (! $bot?->enabled || ! $link || $link->bot_revision !== $bot->revision || ! $notice
            || ! app(MessengerRouting::class)->allows($user, $this->provider)
            || ! $link->{$this->category($notice->data)} || ! $this->maySendCall($user, $notice->data)) {
            $this->finish($id, 'skipped', 'no_longer_authorized');

            return;
        }
        $data = $notice->data;
        if ($link->previews && in_array($data['type'] ?? '', ['telephony_missed', 'telephony_voicemail'], true)) {
            $record = CallRecord::query()->find($data['record_id'] ?? null);
            if ($record) {
                $time = $record->started_at && class_exists(\IntlDateFormatter::class)
                    ? (new \IntlDateFormatter('fa_IR@calendar=persian', \IntlDateFormatter::NONE,
                        \IntlDateFormatter::NONE, config('app.timezone'), \IntlDateFormatter::TRADITIONAL, 'yyyy/MM/dd HH:mm'))
                        ->format($record->started_at)
                    : null;
                $phones = app(\App\Core\ExternalParties\Services\PhoneIdentityService::class);
                $number = $phones->displayNumber($record->caller_number);
                $details = [
                    $data['message'] ?? '',
                    'نام تماس‌گیرنده: '.($record->caller_name ?: 'نامشخص'),
                    'شماره تماس‌گیرنده:',
                    $number ?: 'نامشخص',
                    'زمان تماس: '.($time ?: 'نامشخص'),
                    $record->result === 'closed' && ! $record->target_extension
                        ? 'وضعیت: تماس خارج از ساعت کاری'
                        : 'داخلی: '.($record->target_extension ?: 'بدون داخلی'),
                ];
                if ($record->callback_number && ! str_contains($data['message'] ?? '', $record->callback_number)) {
                    $details[] = 'شمارهٔ اعلام‌شده توسط تماس‌گیرنده:';
                    $details[] = $record->callback_number;
                }
                $data['message'] = implode("\n", $details);
            }
        }
        $text = $this->format($data, $link->previews);
        $parameters = ['chat_id' => $link->chat_id, 'text' => $text];
        if ($this->provider === 'telegram' && $link->previews
            && in_array($data['type'] ?? '', ['telephony_missed', 'telephony_voicemail'], true)) {
            // Only standalone validated phone lines are exposed as phone entities.
            preg_match_all('/^0[1-9][0-9]{9}$/m', $text, $matches, PREG_OFFSET_CAPTURE);
            $entities = [];
            foreach ($matches[0] as [$number, $offset]) {
                $entities[] = ['type' => 'phone_number',
                    'offset' => intdiv(strlen(mb_convert_encoding(substr($text, 0, $offset), 'UTF-16LE', 'UTF-8')), 2),
                    'length' => strlen($number)];
            }
            if ($entities !== []) {
                $parameters['entities'] = $entities;
            }
        }
        try {
            $result = $this->api()->request($bot->token, 'sendMessage', $parameters);
        } catch (RuntimeException) {
            $this->finish($id, 'unknown', 'delivery_unconfirmed');

            return;
        }
        if ($result['ok']) {
            if (($notice->data['type'] ?? '') === 'telephony_voicemail' && $link->calls && $link->voice_files) {
                DB::table($this->provider.'_deliveries')->where('id', $id)->update(['status' => 'sent', 'finished_at' => now(),
                    'audio_status' => 'pending', 'audio_available_at' => now(), 'updated_at' => now()]);
            } else {
                $this->finish($id, 'sent', null);
            }
        } elseif ($result['code'] === 429 && $row->attempts < 5 && ! $this->priorityFallback($row->notification_id)) {
            DB::table($this->provider.'_deliveries')->where('id', $id)->update(['status' => 'pending', 'attempts' => $row->attempts + 1,
                'available_at' => now()->addSeconds(min(3600, max(60, $result['retry_after']))), 'error_code' => 'rate_limited', 'updated_at' => now()]);
        } else {
            $this->finish($id, $result['code'] >= 500 ? 'unknown' : 'failed', $this->provider.'_rejected');
        }
    }

    private function deliverAudio(int $id): void
    {
        $row = DB::table($this->provider.'_deliveries')->where('id', $id)->first();
        $bot = $this->botModel::query()->find(1);
        $link = $this->linkModel::query()->whereKey($row->link_id)->where('user_id', $row->user_id)->first();
        $user = User::query()->find($row->user_id);
        $notice = $user?->isActive() ? $user->notifications()->whereKey($row->notification_id)->first() : null;
        $record = ($notice && ($notice->data['type'] ?? '') === 'telephony_voicemail')
            ? CallRecord::query()->find($notice->data['record_id'] ?? null) : null;
        if (! $bot?->enabled || ! $link || $link->bot_revision !== $bot->revision || ! $link->calls || ! $link->voice_files
            || ! $user || ! app(MessengerRouting::class)->allows($user, $this->provider) || ! $record?->voicemail_path || ! app(TelephonyAccessService::class)->mayRead($record, $user, true)) {
            $this->finishAudio($id, 'skipped');

            return;
        }
        $stream = null;
        try {
            $stream = Storage::disk('local')->readStream($record->voicemail_path);
            if (! is_resource($stream)) {
                $this->finishAudio($id, 'failed');

                return;
            }
            $result = $this->api()->sendVoiceFile($bot->token, $link->chat_id, $stream);
        } catch (\Throwable) {
            $this->finishAudio($id, 'unknown');

            return;
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }
        if ($result['ok']) {
            $this->finishAudio($id, 'sent');
        } elseif ($result['code'] === 429 && $row->audio_attempts < 5 && ! $this->priorityFallback($row->notification_id)) {
            DB::table($this->provider.'_deliveries')->where('id', $id)->update(['audio_status' => 'pending',
                'audio_attempts' => $row->audio_attempts + 1, 'audio_available_at' => now()->addSeconds(min(3600, max(60, $result['retry_after']))), 'updated_at' => now()]);
        } else {
            $this->finishAudio($id, $result['code'] >= 500 ? 'unknown' : 'failed');
        }
    }

    private function priorityFallback(string $notificationId): bool
    {
        return $this->provider === 'telegram' && DB::table('bale_deliveries')
            ->where('notification_id', $notificationId)->where('status', 'waiting_telegram')->exists();
    }

    private function finishAudio(int $id, string $status): void
    {
        DB::table($this->provider.'_deliveries')->where('id', $id)->update(['audio_status' => $status, 'updated_at' => now()]);
    }

    private function maySendCall(User $user, array $data): bool
    {
        if (! in_array($data['type'] ?? '', ['telephony_missed', 'telephony_voicemail'], true)) {
            return true;
        }
        $record = CallRecord::query()->find($data['record_id'] ?? null);

        return $record && app(TelephonyAccessService::class)->mayRead($record, $user, true);
    }

    public function format(array $data, bool $previews): string
    {
        $title = is_string($data['title'] ?? null) ? $data['title'] : 'اعلان جدید';
        $parts = [mb_substr($title, 0, 200)];
        if ($previews && is_string($data['message'] ?? null) && trim($data['message']) !== '') {
            $parts[] = mb_substr($data['message'], 0, 800);
        }
        $url = $data['url'] ?? null;
        $base = rtrim((string) config('app.url'), '/');
        $origin = parse_url($base);
        if (is_string($url) && is_array($origin) && isset($origin['scheme'], $origin['host']) && in_array($origin['scheme'], ['http', 'https'], true)) {
            $parsed = parse_url($url);
            if (is_array($parsed) && ! isset($parsed['user']) && ! isset($parsed['pass']) && ! str_contains($url, '\\')
                && ! preg_match('/[\x00-\x1F\x7F]/', $url) && ! str_starts_with($url, '//')
                && ((! isset($parsed['host']) && str_starts_with($url, '/'))
                    || (($parsed['scheme'] ?? '') === $origin['scheme'] && strcasecmp($parsed['host'] ?? '', $origin['host']) === 0
                        && ($parsed['port'] ?? null) === ($origin['port'] ?? null)))) {
                $parts[] = isset($parsed['host']) ? $url : $base.$url;
            }
        }

        return implode("\n\n", $parts);
    }

    private function finish(int $id, string $status, ?string $error): void
    {
        DB::table($this->provider.'_deliveries')->where('id', $id)->update(['status' => $status, 'error_code' => $error,
            'finished_at' => now(), 'updated_at' => now()]);
    }
}
