<?php

declare(strict_types=1);

namespace App\Modules\Telephony\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

final class WavePromptValidator
{
    public function uploadErrorMessage(mixed $file): string
    {
        return match ($file instanceof UploadedFile ? $file->getError() : null) {
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'فایل از سقف بارگذاری PHP سرور بیشتر است؛ سقف فعلی '.ini_get('upload_max_filesize').' است. سقف برنامه ۲۰ مگابایت است.',
            UPLOAD_ERR_PARTIAL => 'بارگذاری فایل کامل نشد؛ اتصال شبکه را بررسی و دوباره تلاش کنید.',
            UPLOAD_ERR_NO_TMP_DIR, UPLOAD_ERR_CANT_WRITE => 'سرور نتوانست فایل موقت را ذخیره کند؛ پوشهٔ موقت بارگذاری و مجوز نوشتن IIS باید بررسی شود.',
            UPLOAD_ERR_EXTENSION => 'بارگذاری فایل توسط یکی از افزونه‌های PHP سرور متوقف شد.',
            default => 'فایل صوتی به سرور نرسید؛ اندازهٔ فایل و تنظیمات بارگذاری سرور را بررسی و دوباره تلاش کنید.',
        };
    }

    public function validate(UploadedFile $file): void
    {
        $this->inspect($file);
    }

    /** @return array{seconds: float, rate: int, channels: int} */
    public function inspect(UploadedFile $file): array
    {
        $path = $file->getRealPath();
        if ($path === false || ! is_file($path) || ! is_readable($path)) {
            throw ValidationException::withMessages(['audio' => 'فایل صوتی موقت قابل خواندن نیست؛ فایل را دوباره انتخاب کنید. اگر مشکل تکرار شد، دسترسی پوشهٔ موقت بارگذاری روی سرور باید بررسی شود.']);
        }
        $stream = fopen($path, 'rb');
        if ($stream === false) {
            $this->invalid();
        }
        try {
            $length = filesize($path);
            $header = fread($stream, 12);
            if (strlen($header) !== 12 || substr($header, 0, 4) !== 'RIFF' || substr($header, 8, 4) !== 'WAVE') {
                $this->invalid();
            }
            $format = null;
            $dataSize = 0;
            while (ftell($stream) + 8 <= $length) {
                $chunk = fread($stream, 8);
                $size = unpack('Vsize', substr($chunk, 4))['size'];
                $next = ftell($stream) + $size + ($size % 2);
                if ($next > $length || $size > 20971520) {
                    $this->invalid();
                }
                if (substr($chunk, 0, 4) === 'fmt ') {
                    if ($size < 16) {
                        $this->invalid();
                    }
                    $format = unpack('vcodec/vchannels/Vrate/Vbytes/vblock/vbits', fread($stream, 16));
                }
                if (substr($chunk, 0, 4) === 'data') {
                    $dataSize = $size;
                }
                fseek($stream, $next);
            }
            if (! $format || $format['codec'] !== 1 || ! in_array($format['channels'], [1, 2], true)
                || $format['bits'] !== 16 || $format['rate'] < 8000 || $format['rate'] > 48000
                || $dataSize === 0 || $dataSize % ($format['channels'] * 2) !== 0
                || $dataSize > $format['rate'] * $format['channels'] * 2 * 600) {
                $this->invalid();
            }

            return ['seconds' => $dataSize / ($format['rate'] * $format['channels'] * 2), 'rate' => $format['rate'], 'channels' => $format['channels']];
        } finally {
            fclose($stream);
        }
    }

    private function invalid(): never
    {
        throw ValidationException::withMessages(['audio' => 'فایل باید WAV سالم با صدای PCM شانزده‌بیتی، تک‌کاناله یا دوکاناله، نرخ ۸ تا ۴۸ کیلوهرتز و حداکثر ۱۰ دقیقه باشد.']);
    }
}
