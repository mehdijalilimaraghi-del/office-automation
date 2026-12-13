<?php

namespace App\Modules\Intelligence\Services;

use App\Modules\Intelligence\Contracts\DnsResolver;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

final class EndpointPolicy
{
    public function __construct(private DnsResolver $dns) {}

    public function inspect(string $url, array $allowedHosts, bool $allowLan = false): array
    {
        $parts = parse_url($url);
        $host = strtolower(trim($parts['host'] ?? '', '[]'));
        if (! $parts || ($parts['scheme'] ?? '') !== 'https' || ! $host || isset($parts['user'],$parts['pass']) || isset($parts['user']) || isset($parts['fragment']) || isset($parts['query']) || preg_match('/[\x00-\x20\x7f]/', $url) || ! in_array($host, array_map('strtolower', $allowedHosts), true)) {
            throw ValidationException::withMessages(['endpoint' => 'نشانی HTTPS معتبر با میزبان مجاز و بدون رمز، پارامتر یا بخش اضافی لازم است.']);
        }$ips = $this->dns->addresses($host);
        if (! $ips || count($ips) > 32) {
            throw ValidationException::withMessages(['endpoint' => 'نشانی میزبان قابل تشخیص نیست.']);
        }foreach ($ips as $ip) {
            if (! $this->permitted($ip, $allowLan)) {
                throw ValidationException::withMessages(['endpoint' => 'مقصد شبکه مجاز نیست؛ نشانی محلی ویژه یا شبکهٔ داخلیِ تأییدنشده انتخاب شده است.']);
            }
        }

        return ['host' => $host, 'port' => (int) ($parts['port'] ?? 443), 'address' => $ips[0]];
    }

    public function permitted(string $ip, bool $allowLan): bool
    {
        $packed = @inet_pton($ip);
        if ($packed === false) {
            return false;
        }
        if (strlen($packed) === 16 && substr($packed, 0, 12) === str_repeat("\0", 10)."\xff\xff") {
            $ip = inet_ntop(substr($packed, 12));
            $packed = inet_pton($ip);
        }
        if (strlen($packed) === 4) {
            $parts = array_values(unpack('C4', $packed));
            $lan = $parts[0] === 10 || ($parts[0] === 172 && $parts[1] >= 16 && $parts[1] <= 31) || ($parts[0] === 192 && $parts[1] === 168) || ($parts[0] === 100 && $parts[1] >= 64 && $parts[1] <= 127);
            if ($lan) {
                return $allowLan;
            }

            return (bool) filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) && $parts[0] < 224 && $parts[0] !== 0;
        }
        if ((ord($packed[0]) & 254) === 252) {
            return $allowLan;
        }

        // Only global-unicast IPv6. This excludes loopback, link-local, multicast,
        // compatible/mapped tricks and transition mechanisms outside 2000::/3.
        return (ord($packed[0]) & 224) === 32 && substr($packed, 0, 2) !== "\x20\x02" && substr($packed, 0, 4) !== "\x20\x01\x00\x00" && substr($packed, 0, 4) !== "\x20\x01\x0d\xb8";
    }

    public function client(string $url, array $hosts, bool $lan = false): PendingRequest
    {
        if (! extension_loaded('curl')) {
            throw new \DomainException('integration_curl_required');
        }
        $target = $this->inspect($url, $hosts, $lan);
        $address = str_contains($target['address'], ':') ? '['.$target['address'].']' : $target['address'];

        return Http::connectTimeout(5)->timeout(20)->withHeaders(['Accept-Encoding' => 'identity'])->withOptions(['decode_content' => false, 'proxy' => '', 'allow_redirects' => false, 'verify' => true, 'curl' => [CURLOPT_RESOLVE => [$target['host'].':'.$target['port'].':'.$address]], 'progress' => static function ($total, $downloaded) {
            if ($downloaded > 1048576) {
                throw new \RuntimeException('Integration response exceeds limit.');
            }
        }, 'on_headers' => static function ($response) {
            if ((int) $response->getHeaderLine('Content-Length') > 1048576) {
                throw new \RuntimeException('Integration response exceeds limit.');
            }
        }]);
    }
}
