<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Services;

use App\Core\Settings\Models\SystemSetting;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;

final class MozillaVpn
{
    private const KEY = 'notifications.mozilla_vpn.grant';
    private const SCOPE = 'https://identity.mozilla.com/apps/vpn';
    private const PASS = 'https://vpn.mozilla.org/api/v1/fpn/token';

    public function configured(): bool
    {
        $url = config('services.mozilla_vpn.redirect');
        return filled(config('services.mozilla_vpn.client_id')) && filled(config('services.mozilla_vpn.client_secret'))
            && is_string($url) && filter_var($url, FILTER_VALIDATE_URL)
            && (str_starts_with($url, 'https://') || in_array(parse_url($url, PHP_URL_HOST), ['localhost', '127.0.0.1'], true)
                && str_starts_with($url, 'http://'))
            && parse_url($url, PHP_URL_PATH) === route('telegram.mozilla.callback', [], false);
    }

    public function linked(): bool
    {
        return $this->configured() && SystemSetting::where('key', self::KEY)->exists();
    }

    public function authorization(string $state, string $verifier): string
    {
        return 'https://accounts.firefox.com/authorization?'.http_build_query([
            'client_id' => config('services.mozilla_vpn.client_id'),
            'redirect_uri' => config('services.mozilla_vpn.redirect'),
            'scope' => self::SCOPE, 'response_type' => 'code', 'access_type' => 'offline',
            'state' => $state, 'code_challenge_method' => 'S256',
            'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='),
        ], '', '&', PHP_QUERY_RFC3986);
    }

    private function http(): PendingRequest
    {
        $client = Http::acceptJson()->withoutRedirecting()->connectTimeout(4)->timeout(8)
            ->withOptions(['proxy' => '']);
        if (PHP_OS_FAMILY === 'Windows' && defined('CURLSSLOPT_NATIVE_CA')) {
            $client->withOptions(['curl' => [CURLOPT_SSL_OPTIONS => CURLSSLOPT_NATIVE_CA]]);
        }
        return $client;
    }

    private function exchange(#[\SensitiveParameter] array $grant): array
    {
        $response = $this->http()->asForm()->post('https://oauth.accounts.firefox.com/v1/token', [
            'client_id' => config('services.mozilla_vpn.client_id'),
            'client_secret' => config('services.mozilla_vpn.client_secret'), ...$grant,
        ]);
        $body = $response->json();
        if (! $response->successful() || ! is_string($body['access_token'] ?? null) || empty($body['access_token'])
            || (isset($body['scope']) && ! in_array(self::SCOPE, explode(' ', $body['scope']), true))) {
            throw new \RuntimeException('mozilla_grant_rejected');
        }
        return $body;
    }

    private function save(#[\SensitiveParameter] string $refresh): string
    {
        $encrypted = Crypt::encryptString($refresh);
        SystemSetting::updateOrCreate(['key' => self::KEY], ['value' => $encrypted]);
        return $encrypted;
    }

    private function issue(#[\SensitiveParameter] string $access): string
    {
        $response = $this->http()->withToken($access)->get(self::PASS);
        $pass = $response->json('token');
        if (! $response->successful() || ! is_string($pass) || ! preg_match('/\A[A-Za-z0-9._~-]+\z/', $pass)) {
            throw new \RuntimeException('mozilla_pass_rejected');
        }
        return $pass;
    }

    public function connect(#[\SensitiveParameter] string $code, #[\SensitiveParameter] string $verifier): void
    {
        Cache::lock(self::KEY, 40)->block(3, function () use ($code, $verifier) {
            $tokens = $this->exchange(['grant_type' => 'authorization_code', 'code' => $code,
                'code_verifier' => $verifier, 'redirect_uri' => config('services.mozilla_vpn.redirect')]);
            if (empty($tokens['refresh_token'])) {
                throw new \RuntimeException('mozilla_offline_required');
            }
            $this->issue($tokens['access_token']);
            $this->save($tokens['refresh_token']);
        });
    }

    public function forget(): void
    {
        Cache::lock(self::KEY, 40)->block(5, fn () => SystemSetting::where('key', self::KEY)->delete());
    }

    public function proxyOptions(): array
    {
        if (! $this->configured() || ! extension_loaded('curl') || ! defined('CURL_VERSION_HTTPS_PROXY')
            || ! (curl_version()['features'] & CURL_VERSION_HTTPS_PROXY) || ! defined('CURLHEADER_SEPARATE')) {
            throw new \RuntimeException('mozilla_unavailable');
        }
        $pass = Cache::lock(self::KEY, 40)->block(5, function () {
            $encrypted = SystemSetting::where('key', self::KEY)->value('value');
            if (! $encrypted) {
                throw new \RuntimeException('mozilla_not_linked');
            }
            $cacheKey = self::KEY.'.pass.'.hash('sha256', $encrypted);
            if ($cached = Cache::get($cacheKey)) {
                return Crypt::decryptString($cached);
            }
            $refresh = Crypt::decryptString($encrypted);
            $tokens = $this->exchange(['grant_type' => 'refresh_token', 'refresh_token' => $refresh]);
            if (! empty($tokens['refresh_token']) && $tokens['refresh_token'] !== $refresh) {
                $encrypted = $this->save($tokens['refresh_token']);
                $cacheKey = self::KEY.'.pass.'.hash('sha256', $encrypted);
            }
            $pass = $this->issue($tokens['access_token']);
            // Only reuse a pass with a known remaining lifetime. Never cache a failed response.
            $claims = explode('.', $pass)[1] ?? '';
            $expiry = json_decode(base64_decode(strtr($claims, '-_', '+/'), true) ?: '{}', true)['exp'] ?? null;
            if (is_int($expiry) && $expiry > time() + 120) {
                Cache::put($cacheKey, Crypt::encryptString($pass), min(300, $expiry - time() - 120));
            }
            return $pass;
        });

        // Mozilla Remote Settings vpn-serverlist REC. Pin the destination for the bearer header.
        $options = ['proxy' => 'https://p.m1.fastly-masque.net:2499', 'curl' => [
            CURLOPT_NOPROXY => '', CURLOPT_HTTPPROXYTUNNEL => true,
            CURLOPT_PROXY_SSL_VERIFYPEER => true, CURLOPT_PROXY_SSL_VERIFYHOST => 2,
            CURLOPT_HEADEROPT => CURLHEADER_SEPARATE, CURLOPT_PROXYHEADER => ['Proxy-Authorization: Bearer '.$pass],
        ]];
        if (PHP_OS_FAMILY === 'Windows' && defined('CURLOPT_PROXY_SSL_OPTIONS') && defined('CURLSSLOPT_NATIVE_CA')) {
            $options['curl'][CURLOPT_PROXY_SSL_OPTIONS] = CURLSSLOPT_NATIVE_CA;
        }
        return $options;
    }
}
