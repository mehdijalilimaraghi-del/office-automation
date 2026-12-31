<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Services;

use App\Models\User;
use App\Modules\Notifications\Models\BaleBot;
use App\Modules\Notifications\Models\BaleLink;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

abstract class MessengerConnections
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

    public function bot(): ?\Illuminate\Database\Eloquent\Model
    {
        return $this->botModel::query()->find(1);
    }

    public function configure(?string $token, bool $enabled, ?array $transport = null): void
    {
        $existing = $this->bot();
        $token = trim($token ?? '');
        $changed = $token !== '' && (! $existing || ! hash_equals($existing->token, $token));
        if ($enabled && ! $existing && $token === '') {
            throw ValidationException::withMessages(['bot_token' => 'توکن ربات را وارد کنید.']);
        }
        $transport ??= $existing?->transport_config ?? [];
        $transportChanged = $this->provider === 'telegram' && $transport !== ($existing?->transport_config ?? []);
        $username = $existing?->username;
        if ($changed || ($enabled && (! $existing?->enabled || $transportChanged))) {
            $candidate = $changed ? $token : $existing->token;
            try {
                $api = $this->api();
                if ($api instanceof TelegramApi) { $api = $api->usingConfiguration($transport); }
                $identity = $api->request($candidate, 'getMe');
                $webhook = $this->provider === 'telegram' && ! ($identity['ok'] ?? false)
                    ? ['ok' => false] : $api->request($candidate, 'getWebhookInfo');
            } catch (\RuntimeException $error) {
                $message = match ($error->getMessage()) {
                    'messenger_tls_untrusted' => 'گواهی امنیتی اتصال پیام‌رسان تأیید نشد. تنظیمات گواهی PHP را بررسی کنید.',
                    'telegram_php_cli_unavailable' => 'فایل اجرایی PHP برای اتصال تلگرام پیدا نشد. نصب PHP را بررسی کنید.',
                    'telegram_php_ini_unavailable' => 'پردازش تلگرام به فایل php.ini مورد استفاده وب دسترسی ندارد. مجوز خواندن فایل را بررسی کنید.',
                    'telegram_session_unavailable' => 'پوشه خصوصی نشست تلگرام قابل نوشتن نیست. دسترسی سرویس به پوشه storage را بررسی کنید.',
                    'telegram_worker_timeout' => 'مهلت بررسی اتصال تلگرام پایان یافت. دسترسی شبکه و پروکسی را بررسی کنید.',
                    default => 'بررسی اتصال به پیام‌رسان ممکن نشد. دسترسی شبکه و تنظیمات اتصال را بررسی کنید.',
                };
                throw ValidationException::withMessages(['bot_token' => $message]);
            }
            if ($this->provider === 'telegram' && ! ($identity['ok'] ?? false)) {
                $failure = match ($identity['failure'] ?? null) {
                    'api_credentials_invalid' => ['api_id', 'شناسه یا API Hash تلگرام معتبر نیست. مشخصات my.telegram.org را بررسی کنید.'],
                    'bot_token_invalid' => ['bot_token', 'توکن ربات تلگرام معتبر نیست.'],
                    'mozilla_failed' => ['proxy_type', 'دریافت مجوز VPN موزیلا ممکن نشد. اتصال حساب را بررسی کنید.'],
                    'network_failed' => TelegramApi::usesProxy($transport)
                        ? ['proxy_host', 'ارتباط شبکه با تلگرام برقرار نشد. مسیر پروکسی را از سرور بررسی کنید.']
                        : ['bot_token', 'اتصال HTTPS سرور به سرویس تلگرام برقرار نشد. دسترسی شبکه سرور را بررسی کنید.'],
                    'config_timeout' => [empty($transport['proxy_host']) ? 'bot_token' : 'proxy_host',
                        'دریافت پیکربندی اولیه تلگرام در مهلت مقرر انجام نشد. مسیر MTProto و دسترسی شبکه سرور به تلگرام را بررسی کنید.'],
                    'ipc_unavailable' => ['bot_token', 'راه‌اندازی ارتباط داخلی پردازش PHP ممکن نشد. مجوز اجرای پردازش و دسترسی پوشه نشست را بررسی کنید.'],
                    'runtime_incompatible' => ['bot_token', 'محیط اجرای PHP با نیازمندی‌های کتابخانه تلگرام سازگار نیست. نسخه PHP و افزونه‌های آن را بررسی کنید.'],
                    'runtime_missing_extensions' => ['bot_token', 'افزونه‌های PHP موردنیاز MTProto فعال نیستند. برای اتصال مستقیم، گزینه استفاده از پروکسی را خاموش و ذخیره کنید. برای پروکسی، افزونه‌ها را در php.ini وب فعال کنید.'],
                    'session_unavailable' => ['bot_token', 'پوشه خصوصی نشست تلگرام قابل نوشتن نیست. دسترسی سرویس به storage را بررسی کنید.'],
                    'rate_limited' => ['bot_token', 'تلگرام درخواست‌ها را موقتاً محدود کرده است. کمی بعد دوباره تلاش کنید.'],
                    'initialization_failed', 'login_failed' => ['bot_token', 'راه‌اندازی اتصال MTProto ناموفق بود. تنظیمات PHP، شبکه و پروکسی سرور را بررسی کنید.'],
                    default => null,
                };
                if ($failure) {
                    if (($identity['failure'] ?? null) === 'runtime_missing_extensions' && is_array($identity['missing_extensions'] ?? null)) {
                        $missing = array_values(array_intersect(TelegramRuntimeRequirements::EXTENSIONS, $identity['missing_extensions']));
                        if ($missing !== []) { $failure[1] .= ' افزونه‌ها: '.implode(', ', $missing).'.'; }
                    }
                    $reference = TelegramRuntimeFailure::safeReference($identity['reference'] ?? null);
                    if ($reference !== null) {
                        $failure[1] .= ' شناسه پیگیری '.$reference;
                    }
                    throw ValidationException::withMessages([$failure[0] => $failure[1]]);
                }
            }
            if (($identity['code'] ?? 0) >= 500 || ($identity['code'] ?? 0) === 429) {
                throw ValidationException::withMessages(['bot_token' => 'پاسخ معتبر از پیام‌رسان دریافت نشد. اتصال شبکه و تنظیمات پروکسی را بررسی کنید.']);
            }
            if (! $identity['ok'] || ! is_string($identity['result']['username'] ?? null)
                || ! preg_match('/\A[a-zA-Z0-9_]{1,100}\z/', $identity['result']['username'])) {
                throw ValidationException::withMessages(['bot_token' => 'توکن ربات معتبر نیست.']);
            }
            if (! $webhook['ok']) {
                throw ValidationException::withMessages(['bot_token' => 'بررسی وضعیت وب‌هوک ربات ممکن نشد. اتصال تلگرام را بررسی کنید.']);
            }
            if (! empty($webhook['result']['url'])) {
                throw ValidationException::withMessages(['bot_token' => 'ربات باید برای دریافت پیام با polling آزاد باشد و وب‌هوک فعال نداشته باشد.']);
            }
            $username = $identity['result']['username'];
        }
        if (! $existing && ! $changed) {
            return;
        }
        DB::transaction(function () use ($token, $enabled, $changed, $username, $transport, $transportChanged): void {
            $bot = $this->botModel::query()->lockForUpdate()->find(1) ?? new $this->botModel(['id' => 1]);
            if ($changed) {
                $bot->token = $token;
                $bot->username = $username;
                $bot->revision = ($bot->exists ? $bot->revision : 0) + 1;
                $bot->update_offset = 0;
                // Existing links are invalidated by the revision, preserving their audit identity.
                DB::table($this->provider.'_pairing_codes')->delete();
            }
            if ($this->provider === 'telegram') {
                $bot->transport_config = $transport;
                // Bot API and MTProto polling cursors belong to different transports.
                if ($transportChanged) { $bot->update_offset = 0; }
            }
            $bot->enabled = $enabled;
            $bot->save();
        });
    }

    public function issueCode(User $user): string
    {
        $code = bin2hex(random_bytes(24));
        DB::transaction(function () use ($user, $code): void {
            $bot = $this->botModel::query()->lockForUpdate()->find(1);
            abort_unless($user->isActive() && $bot?->enabled, 403);
            abort_if($this->linkModel::query()->where('user_id', $user->id)->where('bot_revision', $bot->revision)->exists(), 409);
            DB::table($this->provider.'_pairing_codes')->updateOrInsert(['user_id' => $user->id], [
                'code_hash' => hash('sha256', $code), 'bot_revision' => $bot->revision, 'expires_at' => now()->addMinutes(10),
            ]);
        });

        return $code;
    }

    public function acceptUpdate(array $update, int $revision): void
    {
        $message = $update['message'] ?? null;
        $chat = $message['chat'] ?? null;
        $from = $message['from'] ?? null;
        if (! is_array($chat) || ! is_array($from) || ($chat['type'] ?? null) !== 'private'
            || ($from['is_bot'] ?? true) || ! isset($chat['id'], $from['id'])
            || ! preg_match('/\A[1-9][0-9]{0,15}\z/', (string) $from['id'])
            || ! preg_match('/\A[1-9][0-9]{0,15}\z/', (string) $chat['id'])
            || ! preg_match('/\A\/start(?:@[a-zA-Z0-9_]+)? ([a-f0-9]{48})\z/', trim((string) ($message['text'] ?? '')), $matches)) {
            return;
        }
        $chatId = (string) $chat['id'];
        $hash = hash_hmac('sha256', $chatId, (string) config('app.key'));
        DB::transaction(function () use ($matches, $chatId, $hash, $revision): void {
            $bot = $this->botModel::query()->lockForUpdate()->find(1);
            if (! $bot?->enabled || $bot->revision !== $revision) {
                return;
            }
            $code = DB::table($this->provider.'_pairing_codes')->where('code_hash', hash('sha256', $matches[1]))
                ->where('bot_revision', $revision)->where('expires_at', '>', now())->lockForUpdate()->first();
            if (! $code || ! User::query()->whereKey($code->user_id)->where('status', 'active')->exists()) {
                return;
            }
            $other = $this->linkModel::query()->where('chat_hash', $hash)->lockForUpdate()->first();
            if ($other && $other->bot_revision !== $revision) {
                $other->delete();
                $other = null;
            }
            if ($other && (int) $other->user_id !== (int) $code->user_id) {
                return;
            }
            $this->linkModel::query()->where('user_id', $code->user_id)->delete();
            $this->linkModel::query()->create(['user_id' => $code->user_id, 'chat_id' => $chatId, 'chat_hash' => $hash,
                'bot_revision' => $revision, 'notifications' => false, 'reminders' => false, 'calls' => false, 'previews' => false, 'voice_files' => false]);
            DB::table($this->provider.'_pairing_codes')->where('user_id', $code->user_id)->delete();
        });
    }

    public function preferences(User $user, array $values): void
    {
        $bot = $this->bot();
        $link = $this->linkModel::query()->where('user_id', $user->id)->where('bot_revision', $bot?->revision ?? 0)->firstOrFail();
        $link->update($values);
    }

    public function sendTest(User $user): string
    {
        $bot = $this->bot();
        $link = $bot ? $this->linkModel::query()->where('user_id', $user->id)
            ->where('bot_revision', $bot->revision)->first() : null;
        if (! $user->isActive() || ! $bot?->enabled || ! $link) {
            return 'unconnected';
        }

        try {
            $result = $this->api()->request($bot->token, 'sendMessage', [
                'chat_id' => $link->chat_id,
                'text' => 'این پیام آزمایشی اتصال اعلان‌های اتوماسیون اداری است.',
            ]);
        } catch (\Throwable) {
            // Transport exceptions can contain credentials. A send may have reached the provider.
            return 'unknown';
        }

        if ($result['ok']) {
            return 'sent';
        }

        return $result['code'] >= 500 ? 'unknown' : 'failed';
    }

    public function disconnect(User $user): void
    {
        DB::transaction(function () use ($user): void {
            $this->botModel::query()->lockForUpdate()->find(1);
            $this->linkModel::query()->where('user_id', $user->id)->delete();
            DB::table($this->provider.'_pairing_codes')->where('user_id', $user->id)->delete();
        });
    }

    public function state(User $user): array
    {
        $bot = $this->bot();
        $link = $bot ? $this->linkModel::query()->where('user_id', $user->id)->where('bot_revision', $bot->revision)->first() : null;

        return ['enabled' => (bool) $bot?->enabled, 'username' => $bot?->username, 'connected' => $link !== null,
            'notifications' => (bool) $link?->notifications, 'reminders' => (bool) $link?->reminders,
            'calls' => (bool) $link?->calls, 'previews' => (bool) $link?->previews, 'voice_files' => (bool) $link?->voice_files];
    }
}
