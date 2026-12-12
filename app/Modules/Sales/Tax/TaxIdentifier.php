<?php

namespace App\Modules\Sales\Tax;

final class TaxIdentifier
{
    public function generate(string $memory, int $serial, \DateTimeInterface $issuedAt): string
    {
        $memory = strtoupper($memory);
        $day = intdiv($issuedAt->getTimestamp(), 86400);
        if (! preg_match('/\A[A-Z0-9]{6}\z/', $memory) || $serial < 1 || $serial > 1099511627775 || $day < 0 || $day > 1048575) {
            throw new \InvalidArgumentException('Invalid fiscal identifier components.');
        }
        $decimal = '';
        foreach (str_split($memory) as $char) {
            $decimal .= ctype_digit($char) ? $char : (string) ord($char);
        }
        $control = $decimal.str_pad((string) $day, 6, '0', STR_PAD_LEFT).str_pad((string) $serial, 12, '0', STR_PAD_LEFT);

        return $memory.strtoupper(str_pad(dechex($day), 5, '0', STR_PAD_LEFT).str_pad(dechex($serial), 10, '0', STR_PAD_LEFT)).$this->checkDigit($control);
    }

    private function checkDigit(string $number): int
    {
        $d = [[0, 1, 2, 3, 4, 5, 6, 7, 8, 9], [1, 2, 3, 4, 0, 6, 7, 8, 9, 5], [2, 3, 4, 0, 1, 7, 8, 9, 5, 6], [3, 4, 0, 1, 2, 8, 9, 5, 6, 7], [4, 0, 1, 2, 3, 9, 5, 6, 7, 8], [5, 9, 8, 7, 6, 0, 4, 3, 2, 1], [6, 5, 9, 8, 7, 1, 0, 4, 3, 2], [7, 6, 5, 9, 8, 2, 1, 0, 4, 3], [8, 7, 6, 5, 9, 3, 2, 1, 0, 4], [9, 8, 7, 6, 5, 4, 3, 2, 1, 0]];
        $p = [[0, 1, 2, 3, 4, 5, 6, 7, 8, 9], [1, 5, 7, 6, 2, 8, 3, 0, 9, 4], [5, 8, 0, 3, 7, 9, 6, 1, 4, 2], [8, 9, 1, 6, 0, 4, 3, 5, 2, 7], [9, 4, 5, 3, 1, 2, 6, 8, 7, 0], [4, 2, 8, 6, 5, 7, 3, 9, 0, 1], [2, 7, 9, 3, 8, 0, 6, 4, 1, 5], [7, 0, 4, 6, 9, 1, 3, 2, 5, 8]];
        $inverse = [0, 4, 3, 2, 1, 5, 6, 7, 8, 9];
        $c = 0;
        foreach (str_split(strrev($number)) as $i => $char) {
            $c = $d[$c][$p[($i + 1) % 8][(int) $char]];
        }

        return $inverse[$c];
    }
}
