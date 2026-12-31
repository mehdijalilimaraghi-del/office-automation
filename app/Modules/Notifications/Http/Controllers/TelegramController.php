<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Notifications\Services\MozillaVpn;
use App\Modules\Notifications\Services\TelegramConnections;
use App\Modules\Notifications\Services\TelegramApi;
use App\Modules\Notifications\Services\TelegramProxySecret;
use App\Modules\Notifications\Services\TelegramRuntimeFailure;
use App\Modules\Notifications\Services\TelegramRuntimeRequirements;
use App\Modules\Notifications\Services\MessengerRouting;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

final class TelegramController extends Controller
{
    public function mozillaStart(Request $request, MozillaVpn $vpn)
    {
        abort_unless($vpn->configured() && route('telegram.mozilla.callback') === config('services.mozilla_vpn.redirect'), 422);
        $state = bin2hex(random_bytes(32));
        $verifier = bin2hex(random_bytes(32));
        $request->session()->put('mozilla_flow', [
            'state' => $state, 'verifier' => $verifier, 'user' => $request->user()->id, 'expires' => time() + 600,
        ]);
        return Inertia::location($vpn->authorization($state, $verifier));
    }

    public function mozillaCallback(Request $request, MozillaVpn $vpn)
    {
        $flow = $request->session()->pull('mozilla_flow');
        abort_unless($vpn->configured() && $flow && $flow['expires'] >= time() && $flow['user'] === $request->user()->id
            && is_string($request->query('state')) && hash_equals($flow['state'], $request->query('state')), 403);
        $code = $request->query('code');
        try {
            if (! is_string($code) || $code === '' || strlen($code) > 2048) {
                throw new \RuntimeException('denied');
            }
            $vpn->connect($code, $flow['verifier']);
            $feedback = 'مجوز موزیلا تأیید شد. مسیر داخلی را آزمایش و ذخیره کنید.';
        } catch (\Throwable) {
            $feedback = 'اتصال تأیید نشد. مجوز VPN، دسترسی آفلاین و تنظیمات برنامه در موزیلا را بررسی کنید.';
        }
        return redirect()->route('telegram.settings.edit')->with('mozilla_feedback', $feedback)
            ->header('Referrer-Policy', 'no-referrer');
    }

    public function mozillaForget(Request $request, MozillaVpn $vpn)
    {
        $request->session()->forget('mozilla_flow');
        $vpn->forget();
        return back()->with('success', 'مجوز ذخیره‌شده موزیلا از سامانه حذف شد.');
    }

    public function edit(TelegramConnections $connections)
    {
        $bot = $connections->bot();
        $config = $bot?->transport_config ?? [];
        return Inertia::render('Core/Settings/Telegram', ['bot' => [
            'mozilla_ready' => app(MozillaVpn::class)->configured() && route('telegram.mozilla.callback') === config('services.mozilla_vpn.redirect'),
            'mozilla_linked' => app(MozillaVpn::class)->linked(),
            'mozilla_feedback' => session('mozilla_feedback'),
            'missingExtensions' => TelegramRuntimeRequirements::missingExtensions(),
            'enabled' => (bool) $bot?->enabled, 'username' => $bot?->username,
            'has_token' => $bot !== null && $bot->token !== '',
            'proxy_type' => $config['proxy_type'] ?? 'mtproto', 'local_port' => $config['local_port'] ?? 1080,
            'use_proxy' => TelegramApi::usesProxy($config),
            'api_id' => $config['api_id'] ?? null, 'has_api_hash' => ! empty($config['api_hash']),
            'proxy_host' => $config['proxy_host'] ?? '', 'proxy_port' => $config['proxy_port'] ?? 443,
            'has_proxy_secret' => ! empty($config['proxy_secret']),
            'lastPollAt' => $bot?->last_poll_at?->toIso8601String(), 'lastError' => $bot?->last_error,
        ]]);
    }

    public function configure(Request $request, TelegramConnections $connections)
    {
        $request->validate(['enabled' => ['required', 'boolean']]);
        [$token, $config] = $this->connectionData($request, $connections);
        $connections->configure($token, $request->boolean('enabled'), $config);
        return back()->with('success', 'تنظیمات تلگرام ذخیره شد.');
    }

    private function connectionData(Request $request, TelegramConnections $connections, bool $testProxy = false): array
    {
        $useProxy = $testProxy || ($request->has('use_proxy')
            ? $request->boolean('use_proxy') : $request->filled('proxy_host'));
        $proxyRequested = $useProxy && $request->input('proxy_type', 'mtproto') === 'mtproto';
        $data = $request->validate([
            'proxy_type' => ['sometimes', 'in:mtproto,firefox,mozilla'],
            'local_port' => $useProxy && $request->input('proxy_type') === 'firefox' ? ['required','integer','between:1024,65535'] : ['exclude'],
            'bot_token' => ['nullable', 'string', 'max:256', 'regex:/\A[0-9]+:[A-Za-z0-9_-]+\z/'],
            'use_proxy' => ['sometimes', 'boolean'],
            'api_id' => $proxyRequested ? ['nullable', 'integer', 'min:1', 'max:2147483647'] : ['exclude'],
            'api_hash' => $proxyRequested ? ['nullable', 'string', 'regex:/\A[a-fA-F0-9]{32}\z/'] : ['exclude'],
            'proxy_host' => $proxyRequested ? ['nullable', 'string', 'max:253', 'regex:/\A[a-zA-Z0-9.:-]+\z/'] : ['exclude'],
            'proxy_port' => $proxyRequested ? ['nullable', 'integer', 'between:1,65535'] : ['exclude'],
            'proxy_secret' => $proxyRequested ? ['nullable', 'string', 'max:600'] : ['exclude'],
        ]);
        $bot = $connections->bot();
        $old = $bot?->transport_config ?? [];
        $config = ['use_proxy' => $useProxy, 'api_id' => isset($data['api_id']) ? (int) $data['api_id'] : ($old['api_id'] ?? null),
            'api_hash' => ($data['api_hash'] ?? '') ?: ($old['api_hash'] ?? ''),
            'proxy_host' => $data['proxy_host'] ?? ($old['proxy_host'] ?? ''), 'proxy_port' => (int) ($data['proxy_port'] ?? $old['proxy_port'] ?? 443),
            'proxy_secret' => ($data['proxy_secret'] ?? '') ?: ($old['proxy_secret'] ?? '')];
        if (($data['proxy_type'] ?? '') === 'mozilla') {
            if ($useProxy && ! app(MozillaVpn::class)->linked()) {
                throw ValidationException::withMessages(['proxy_type' => 'ابتدا مجوز VPN موزیلا را دریافت کنید.']);
            }
            $config['proxy_type'] = 'mozilla';
            return [$data['bot_token'] ?? null, $config, $bot];
        }
        if (($data['proxy_type'] ?? 'mtproto') === 'firefox') {
            $config['proxy_type'] = 'firefox';
            $config['local_port'] = (int) ($data['local_port'] ?? $old['local_port'] ?? 1080);
            return [$data['bot_token'] ?? null, $config, $bot];
        }
        if ($useProxy) {
            if (! $config['api_id']) { throw ValidationException::withMessages(['api_id' => 'شناسه API تلگرام را برای پروکسی وارد کنید.']); }
            if (! $config['api_hash']) { throw ValidationException::withMessages(['api_hash' => 'API Hash تلگرام را برای پروکسی وارد کنید.']); }
            if (! $config['proxy_host']) { throw ValidationException::withMessages(['proxy_host' => 'آدرس پروکسی را وارد کنید.']); }
            $secret = TelegramProxySecret::normalize($config['proxy_secret']);
            if ($secret === null) {
                throw ValidationException::withMessages(['proxy_secret' => 'کد پروکسی معتبر نیست. مقدار Secret از لینک پروکسی یا کد هگزادسیمال را وارد کنید.']);
            }
            $config['proxy_secret'] = $secret;
        }
        return [$data['bot_token'] ?? null, $config, $bot];
    }

    public function testProxy(Request $request, TelegramConnections $connections, TelegramApi $api)
    {
        [$token, $config, $bot] = $this->connectionData($request, $connections, true);
        $token = $token ?: $bot?->token;
        if (! $token) { throw ValidationException::withMessages(['bot_token' => 'ابتدا توکن ربات را وارد یا ذخیره کنید.']); }
        try {
            $result = $api->usingConfiguration($config)->request($token, 'getMe');
        } catch (\RuntimeException) {
            return response()->json(['ok' => false, 'message' => 'اجرای آزمون پروکسی ممکن نشد. تنظیمات PHP و دسترسی سرور را بررسی کنید.']);
        }
        if (($result['ok'] ?? false) && is_string($result['result']['username'] ?? null)) {
            return response()->json(['ok' => true, 'message' => 'اتصال ربات از مسیر پروکسی تأیید شد. تنظیمات هنوز ذخیره نشده است.']);
        }
        $message = match ($result['failure'] ?? null) {
            'bot_token_invalid' => 'توکن ربات معتبر نیست.',
            'api_credentials_invalid' => 'شناسه یا API Hash تلگرام معتبر نیست.',
            'runtime_missing_extensions' => 'افزونه‌های لازم PHP فعال نیستند.',
            'config_timeout' => 'پاسخ اولیه تلگرام از مسیر پروکسی در مهلت مقرر دریافت نشد.',
            'mozilla_failed' => 'تمدید مجوز یا دریافت دسترسی VPN از موزیلا ممکن نشد.',
            'network_failed' => ($config['proxy_type'] ?? '') === 'firefox'
                ? 'ارتباط از پروکسی محلی برقرار نشد. اجرای ابزار، پورت، اتصال حساب و دسترسی آن به تلگرام را بررسی کنید.'
                : 'ارتباط از پروکسی تلگرام برقرار نشد.',
            default => 'اتصال از مسیر پروکسی تأیید نشد. تنظیمات و دسترسی شبکه سرور را بررسی کنید.',
        };
        if (is_array($result['missing_extensions'] ?? null)) {
            $missing = array_values(array_intersect(\App\Modules\Notifications\Services\TelegramRuntimeRequirements::EXTENSIONS, $result['missing_extensions']));
            if ($missing !== []) { $message .= ' '.implode(', ', $missing); }
        }
        $reference = TelegramRuntimeFailure::safeReference($result['reference'] ?? null);
        return response()->json(['ok' => false, 'message' => $message, 'reference' => $reference]);
    }

    public function pair(Request $request, TelegramConnections $connections)
    {
        return back()->with('telegram_pairing_code', $connections->issueCode($request->user()));
    }

    public function destroy(TelegramConnections $connections)
    {
        $removed = $connections->deleteConfiguration();
        request()->session()->forget('mozilla_flow');
        app(MozillaVpn::class)->forget();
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
