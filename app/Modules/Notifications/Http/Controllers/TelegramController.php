<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Notifications\Services\TelegramConnections;
use App\Modules\Notifications\Services\TelegramProxySecret;
use App\Modules\Notifications\Services\MessengerRouting;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

final class TelegramController extends Controller
{
    public function edit(TelegramConnections $connections)
    {
        $bot = $connections->bot();
        $config = $bot?->transport_config ?? [];
        return Inertia::render('Core/Settings/Telegram', ['bot' => [
            'missingExtensions' => array_values(array_filter(['gmp', 'openssl', 'mbstring', 'xml', 'fileinfo', 'iconv', 'gd'],
                static fn (string $extension): bool => ! extension_loaded($extension))),
            'enabled' => (bool) $bot?->enabled, 'username' => $bot?->username,
            'api_id' => $config['api_id'] ?? null, 'has_api_hash' => ! empty($config['api_hash']),
            'proxy_host' => $config['proxy_host'] ?? '', 'proxy_port' => $config['proxy_port'] ?? 443,
            'has_proxy_secret' => ! empty($config['proxy_secret']),
            'lastPollAt' => $bot?->last_poll_at?->toIso8601String(), 'lastError' => $bot?->last_error,
        ]]);
    }

    public function configure(Request $request, TelegramConnections $connections)
    {
        $data = $request->validate([
            'bot_token' => ['nullable', 'string', 'max:256', 'regex:/\A[0-9]+:[A-Za-z0-9_-]+\z/'],
            'enabled' => ['required', 'boolean'], 'api_id' => ['required', 'integer', 'min:1', 'max:2147483647'],
            'api_hash' => ['nullable', 'string', 'regex:/\A[a-fA-F0-9]{32}\z/'],
            'proxy_host' => ['nullable', 'string', 'max:253', 'regex:/\A[a-zA-Z0-9.:-]+\z/'],
            'proxy_port' => ['required', 'integer', 'between:1,65535'],
            'proxy_secret' => ['nullable', 'string', 'max:600'],
        ]);
        $old = $connections->bot()?->transport_config ?? [];
        $config = ['api_id' => (int) $data['api_id'], 'api_hash' => ($data['api_hash'] ?? '') ?: ($old['api_hash'] ?? ''),
            'proxy_host' => $data['proxy_host'] ?? '', 'proxy_port' => (int) $data['proxy_port'],
            'proxy_secret' => ($data['proxy_secret'] ?? '') ?: ($old['proxy_secret'] ?? '')];
        if (! $config['api_hash']) { throw ValidationException::withMessages(['api_hash' => 'API Hash تلگرام را وارد کنید.']); }
        if ($config['proxy_host']) {
            $secret = TelegramProxySecret::normalize($config['proxy_secret']);
            if ($secret === null) {
                throw ValidationException::withMessages(['proxy_secret' => 'کد پروکسی معتبر نیست. مقدار Secret از لینک پروکسی یا کد هگزادسیمال را وارد کنید.']);
            }
            $config['proxy_secret'] = $secret;
        } else { $config['proxy_secret'] = ''; }
        $connections->configure($data['bot_token'] ?? null, (bool) $data['enabled'], $config);
        return back()->with('success', 'تنظیمات تلگرام ذخیره شد.');
    }

    public function pair(Request $request, TelegramConnections $connections)
    {
        return back()->with('telegram_pairing_code', $connections->issueCode($request->user()));
    }

    public function destroy(TelegramConnections $connections)
    {
        $removed = $connections->deleteConfiguration();
        return back()->with('success', $removed ? 'تنظیمات ربات تلگرام و اتصال کاربران حذف شد.'
            : 'تنظیمات ربات حذف شد، اما پاک‌کردن فایل نشست خصوصی ممکن نشد. دسترسی پوشه storage را بررسی کنید.');
    }

    public function preferences(Request $request, TelegramConnections $connections)
    {
        $data = $request->validate(['notifications' => ['required', 'boolean'], 'reminders' => ['required', 'boolean'],
            'calls' => ['required', 'boolean'], 'previews' => ['required', 'boolean'], 'voice_files' => ['required', 'boolean']]);
        $data['voice_files'] = $data['calls'] && $data['voice_files'];
        $connections->preferences($request->user(), $data);
        return back()->with('success', 'ترجیحات تلگرام ذخیره شد.');
    }

    public function disconnect(Request $request, TelegramConnections $connections)
    {
        $connections->disconnect($request->user());
        return back()->with('success', 'اتصال حساب تلگرام قطع شد.');
    }

    public function mode(Request $request, MessengerRouting $routing)
    {
        $data = $request->validate(['mode' => ['required', 'in:telegram,bale,both,telegram_first']]);
        $routing->save($request->user(), $data['mode']);
        return back()->with('success', 'روش ارسال پیام ذخیره شد.');
    }
}
