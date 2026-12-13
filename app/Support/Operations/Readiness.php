<?php

namespace App\Support\Operations;

use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class Readiness
{
    public function report(bool $offline = false): array
    {
        $checks = [];
        $add = function (string $key, bool $ok, string $label, string $action, bool $warning = false) use (&$checks) {
            $checks[] = ['key' => $key, 'status' => $ok ? 'ok' : ($warning ? 'warning' : 'failed'), 'label' => $label, 'action' => $ok ? 'آماده' : $action];
        };
        $add('php', version_compare(PHP_VERSION, '8.4.1', '>='), 'نسخهٔ PHP', 'PHP همین فرایند باید حداقل8.4.1 باشد.');
        foreach (['pdo_sqlsrv', 'openssl', 'mbstring', 'fileinfo', 'curl', 'zip', 'gd', 'intl'] as $extension) {
            $add('extension_'.$extension, extension_loaded($extension), 'افزونهٔ '.$extension, 'افزونه را برای PHP فرایند وب و CLI فعال کنید.');
        }
        $add('app_key', is_string(config('app.key')) && Encrypter::supported(str_starts_with(config('app.key'), 'base64:') ? (base64_decode(substr(config('app.key'), 7), true) ?: '') : config('app.key'), config('app.cipher', 'AES-256-CBC')), 'کلید رمزنگاری برنامه', 'کلید معتبر و پایدار برنامه را از مسیر امن تنظیم و پشتیبان‌گیری کنید.');
        $production = app()->environment('production');
        $add('debug', ! $production || ! config('app.debug'), 'نمایش خطای تولید', 'APP_DEBUG در Production باید غیرفعال باشد.');
        $add('cookie', ! $production || config('session.secure'), 'کوکی امن نشست', 'برای انتشار HTTPS، SESSION_SECURE_COOKIE=true تنظیم شود؛ تنظیم فعلی خودکار تغییر نمی‌کند.', true);
        $add('cache', ! in_array(config('cache.default'), ['array', 'null'], true), 'کش پایدار', 'برای اجرای چندفرایندی، کش پایدار مشترک تنظیم کنید.', true);
        $add('storage', is_dir(storage_path('app/private')) && is_writable(storage_path('app/private')), 'فضای خصوصی فایل‌ها', 'مجوز پوشهٔ خصوصی را برای هویت واقعی فرایند وب بررسی کنید.');
        $add('manifest', is_file(public_path('build/manifest.json')), 'خروجی Build رابط', 'Build از manifestهای ثبت‌شدهٔ همان نسخه تهیه شود.');
        $upload = ini_get('upload_tmp_dir') ?: sys_get_temp_dir();
        $add('upload_tmp', is_dir($upload) && is_writable($upload), 'پوشهٔ موقت آپلود', 'پوشهٔ موقت قابل نوشتن برای IIS/PHP تعیین کنید؛ نتیجهٔ CLI به‌تنهایی IIS را تأیید نمی‌کند.');
        $bytes = static function (string $value): int {
            $value = trim($value);
            if ($value === '0' || $value === '-1') {
                return PHP_INT_MAX;
            }$number = (float) $value;
            $suffix = strtolower(substr($value, -1));

            return (int) ($number * match ($suffix) {
                'g' => 1073741824,'m' => 1048576,'k' => 1024,default => 1
            });
        };
        $add('upload_size', $bytes((string) ini_get('upload_max_filesize')) >= 20 * 1024 * 1024 && $bytes((string) ini_get('post_max_size')) >= 24 * 1024 * 1024, 'ظرفیت آپلود فایل', 'برای سقف۲۰مگابایت برنامه، upload_max_filesize و post_max_size را با حاشیهٔ مناسب، مثلاً۳۲M بررسی کنید.', true);
        $trust = config('database.connections.'.config('database.default').'.trust_server_certificate', false);
        $add('database_certificate', ! $production || ! filter_var($trust, FILTER_VALIDATE_BOOLEAN), 'اعتبارسنجی گواهی دیتابیس', 'در Production گواهی معتبر SQL Server و زنجیرهٔ اعتماد تنظیم شود؛ دورزدن اعتبارسنجی خودکار انجام نمی‌شود.', true);
        $runtime = [];
        if (! $offline) {
            try {
                DB::select('SELECT 1 AS healthy');
                $add('database', true, 'اتصال پایگاه داده', '');
                $pending = DB::table('migrations')->pluck('migration')->all();
                $expected = array_map(fn ($p) => basename($p, '.php'), glob(database_path('migrations/*.php')));
                $add('migrations', count(array_diff($expected, $pending)) === 0, 'ساختار پایگاه داده', 'Migrationهای تأییدشدهٔ نسخه را با اسکریپت انتشار و Backup بررسی کنید.');
            } catch (\Throwable) {
                $add('database', false, 'اتصال یا ساختار پایگاه داده', 'اتصال، TLS و Migrationها را بررسی کنید؛ جزئیات اتصال در این گزارش نمایش داده نمی‌شود.');
            }
            try {
                $probe = 'office.readiness.'.bin2hex(random_bytes(8));
                Cache::put($probe, 'ready', 10);
                $ok = Cache::get($probe) === 'ready';
                Cache::forget($probe);
                $add('cache_io', $ok, 'خواندن و نوشتن کش', 'تنظیم و مجوز کش را بررسی کنید.');
                $runtime = app(RuntimeHealth::class)->snapshot();
                $add('scheduler', ($runtime['scheduler']['age_seconds'] ?? 999999) < 180, 'اجرای زمان‌بندی', 'Scheduler باید هر دقیقه با PHP و مسیر نسخهٔ فعال اجرا شود.', true);
                $add('worker', config('queue.default') === 'sync' || ($runtime['worker']['age_seconds'] ?? 999999) < 120, 'پردازش صف', 'برای صف غیرهم‌زمان، worker تحت ناظر با بازیابی خودکار اجرا شود.', true);
            } catch (\Throwable) {
                $add('cache_io', false, 'خواندن و نوشتن کش', 'کش و پایش فرایندها در دسترس نیست.');
            }
        }
        $counts = [];
        if (! $offline) {
            foreach (['jobs', 'failed_jobs', 'integration_jobs', 'automation_runs'] as $table) {
                try {
                    if (Schema::hasTable($table)) {
                        $counts[$table] = DB::table($table)->count();
                    }
                } catch (\Throwable) {
                    $counts[$table] = null;
                }
            }
        }

        return ['schema_version' => 1, 'observed_at' => now('UTC')->toIso8601String(), 'environment' => app()->environment(), 'php' => PHP_VERSION, 'mode' => $offline ? 'offline' : 'connected', 'checks' => $checks, 'runtime' => $runtime, 'queue_counts' => $counts, 'healthy' => ! collect($checks)->contains('status', 'failed')];
    }

    public function retention(int $days): array
    {
        if ($days < 30 || $days > 3650) {
            throw new \InvalidArgumentException('Retention window must be30..3650 days.');
        }$cutoff = now()->subDays($days);
        $candidates = [];
        foreach (['audit_logs', 'notifications', 'telephony_call_records', 'automation_runs', 'integration_jobs'] as $table) {
            if (Schema::hasTable($table) && Schema::hasColumn($table, 'created_at')) {
                $candidates[$table] = DB::table($table)->where('created_at', '<', $cutoff)->count();
            }
        }

        return ['mode' => 'dry_run', 'destructive_execution_available' => false, 'cutoff' => $cutoff->toIso8601String(), 'candidates' => $candidates, 'note' => 'این گزارش مجوز حذف نیست؛ تعهد نگهداری، پرونده‌های باز، داده‌های مالی، Backup و تأیید مالک باید جداگانه بررسی شوند.'];
    }
}
