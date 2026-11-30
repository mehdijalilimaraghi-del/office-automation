<?php

declare(strict_types=1);

namespace App\Modules\Telephony\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

final class FaxTiffInspector
{
    public function pages(UploadedFile $file): int
    {
        $stream = fopen($file->getRealPath(), 'rb');
        if ($stream === false) {
            $this->invalid();
        }
        try {
            $size = $file->getSize();
            $read = function (int $offset, int $length) use ($stream, $size): string {
                if ($offset < 0 || $length < 0 || $offset + $length > $size || fseek($stream, $offset) !== 0) {
                    $this->invalid();
                }
                $bytes = fread($stream, $length);
                if (strlen($bytes) !== $length) {
                    $this->invalid();
                }

                return $bytes;
            };
            $header = $read(0, 8);
            $little = substr($header, 0, 2) === 'II';
            if (! $little && substr($header, 0, 2) !== 'MM') {
                $this->invalid();
            }
            $short = fn (string $bytes): int => unpack($little ? 'v' : 'n', $bytes)[1];
            $long = fn (string $bytes): int => unpack($little ? 'V' : 'N', $bytes)[1];
            if ($short(substr($header, 2, 2)) !== 42) {
                $this->invalid();
            }
            $offset = $long(substr($header, 4));
            $seen = [];
            while ($offset !== 0) {
                if ($offset < 8 || isset($seen[$offset]) || count($seen) >= 100) {
                    $this->invalid();
                }
                $seen[$offset] = true;
                $count = $short($read($offset, 2));
                if ($count < 1 || $count > 256) {
                    $this->invalid();
                }
                $entries = $read($offset + 2, $count * 12 + 4);
                $tags = [];
                for ($index = 0; $index < $count; $index++) {
                    $entry = substr($entries, $index * 12, 12);
                    $tag = $short(substr($entry, 0, 2));
                    if (! in_array($tag, [256, 257, 258, 259, 262, 273, 277, 279], true)) {
                        continue;
                    }
                    $type = $short(substr($entry, 2, 2));
                    $items = $long(substr($entry, 4, 4));
                    if (! in_array($type, [3, 4], true) || $items < 1 || $items > 4096) {
                        $this->invalid();
                    }
                    $width = $type === 3 ? 2 : 4;
                    $values = $items * $width <= 4 ? substr($entry, 8) : $read($long(substr($entry, 8, 4)), $items * $width);
                    $tags[$tag] = [];
                    for ($item = 0; $item < $items; $item++) {
                        $tags[$tag][] = $type === 3 ? $short(substr($values, $item * $width, $width)) : $long(substr($values, $item * $width, $width));
                    }
                }
                $width = $tags[256][0] ?? 0;
                $height = $tags[257][0] ?? 0;
                if ($width < 1 || $width > 5000 || $height < 1 || $height > 100000 || $width * $height > 40000000
                    || ($tags[258] ?? [1]) !== [1] || ($tags[277] ?? [1]) !== [1]
                    || ! in_array($tags[259][0] ?? 1, [1, 2, 3, 4, 32773], true)
                    || ! in_array($tags[262][0] ?? -1, [0, 1], true)
                    || empty($tags[273]) || count($tags[273]) !== count($tags[279] ?? [])) {
                    $this->invalid();
                }
                foreach ($tags[273] as $index => $start) {
                    if ($start < 8 || $tags[279][$index] < 1 || $start + $tags[279][$index] > $size) {
                        $this->invalid();
                    }
                }
                $offset = $long(substr($entries, $count * 12, 4));
            }
            if ($seen === []) {
                $this->invalid();
            }

            return count($seen);
        } finally {
            fclose($stream);
        }
    }

    private function invalid(): never
    {
        throw ValidationException::withMessages(['original' => 'فایل TIFF فکس معتبر نیست یا از محدودهٔ مجاز صفحه خارج است.']);
    }
}
