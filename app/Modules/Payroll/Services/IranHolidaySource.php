<?php

namespace App\Modules\Payroll\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

final class IranHolidaySource
{
    public const SOURCE = 'https://www.persian-calendar.com/developers';

    public function __construct(private PayrollCalendar $calendar) {}

    /** @return array{days: array, fingerprint: string} */
    public function fetch(int $year): array
    {
        try {
            $request = Http::acceptJson()->withUserAgent('OfficeAutomation/1.0')
                ->withoutRedirecting()->timeout(15)->connectTimeout(5);
            // Windows installations can use the OS trust store while retaining TLS verification.
            if (PHP_OS_FAMILY === 'Windows' && defined('CURLSSLOPT_NATIVE_CA') && defined('CURLOPT_SSL_OPTIONS')) {
                $request->withOptions(['curl' => [CURLOPT_SSL_OPTIONS => CURLSSLOPT_NATIVE_CA]]);
            }
            $response = $request->get('https://www.persian-calendar.com/api/holidays', ['year' => $year]);
        } catch (ConnectionException $e) {
            throw new RuntimeException('دریافت تعطیلات ممکن نشد. اتصال اینترنت سرور را بررسی کنید.', previous: $e);
        }

        if (! $response->successful() || strlen($response->body()) > 1_000_000) {
            throw new RuntimeException('منبع تقویم پاسخ معتبر نداد. دوباره تلاش کنید.');
        }
        $body = $response->json();
        if (! is_array($body) || ($body['year'] ?? null) !== $year || ! is_array($body['data'] ?? null) || count($body['data']) > 366) {
            throw new RuntimeException('ساختار پاسخ منبع تقویم معتبر نیست.');
        }

        $days = [];
        $lengths = [];
        foreach ($body['data'] as $row) {
            $month = $row['month_sh'] ?? null;
            $day = $row['day_sh'] ?? null;
            if (($row['year_sh'] ?? null) !== $year || ! is_int($month) || $month < 1 || $month > 12
                || ! is_int($day) || ! is_bool($row['estimate'] ?? null) || ! is_array($row['events'] ?? null)) {
                throw new RuntimeException('تاریخ‌های دریافتی از منبع تقویم معتبر نیستند.');
            }
            $lengths[$month] ??= count($this->calendar->days($year, $month));
            if ($day < 1 || $day > $lengths[$month]) {
                throw new RuntimeException('تاریخ‌های دریافتی از منبع تقویم معتبر نیستند.');
            }
            $titles = [];
            foreach ($row['events'] as $event) {
                if (($event['is_holiday'] ?? false) === true && is_string($event['title_fa'] ?? null)) {
                    $titles[] = mb_substr($event['title_fa'], 0, 250);
                }
            }
            if ($titles) {
                $key = sprintf('%02d/%02d', $month, $day);
                if (isset($days[$key])) {
                    throw new RuntimeException('منبع تقویم تاریخ تکراری برگرداند.');
                }
                $days[$key] = ['month' => $month, 'day' => $day, 'title' => implode('، ', array_unique($titles)), 'estimate' => $row['estimate']];
            }
        }
        if (! $days) {
            throw new RuntimeException('برای این سال تعطیلی معتبری از منبع دریافت نشد.');
        }
        ksort($days);
        $days = array_values($days);

        return ['days' => $days, 'fingerprint' => hash('sha256', json_encode([$year, $days], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE))];
    }
}
