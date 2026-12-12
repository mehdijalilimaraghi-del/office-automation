<?php

namespace App\Modules\Sales\Services;

use Illuminate\Validation\ValidationException;

class SalesCalculator
{
    public function money(string $value, string $currency): int
    {
        if (! in_array($currency, ['IRR', 'IRT'], true) || ! preg_match('/\A([0-9]{1,12})(?:\.([0-9]))?\z/', $value, $m) || ($currency === 'IRR' && isset($m[2]))) {
            $this->fail();
        }
        $v = (int) $m[1] * ($currency === 'IRT' ? 10 : 1) + (isset($m[2]) ? (int) $m[2] : 0);
        if ($v > 100000000000) {
            $this->fail();
        }

        return $v;
    }

    private function divide(int $n, int $d, string $rounding): int
    {
        return intdiv($n + ($rounding === 'half_up' ? intdiv($d, 2) : 0), $d);
    }

    public function calculate(array $rows, string $currency, string $rounding): array
    {
        if (! in_array($currency, ['IRR', 'IRT'], true) || ! in_array($rounding, ['half_up', 'floor'], true) || count($rows) < 1 || count($rows) > 200) {
            $this->fail();
        }
        $out = ['lines' => [], 'subtotal_rial' => 0, 'discount_rial' => 0, 'tax_rial' => 0, 'total_rial' => 0];
        foreach ($rows as $line) {
            $quantity = (string) ($line['quantity'] ?? '');
            if (! preg_match('/\A([0-9]{1,4})(?:\.([0-9]{1,3}))?\z/', $quantity, $m)) {
                $this->fail();
            }
            $q = (int) $m[1] * 1000 + (int) str_pad($m[2] ?? '', 3, '0');
            if ($q < 1 || $q > 1000000) {
                $this->fail();
            }
            $price = $this->money((string) ($line['unit_price'] ?? ''), $currency);
            foreach (['discount_bps', 'tax_bps'] as $key) {
                if (! isset($line[$key]) || filter_var($line[$key], FILTER_VALIDATE_INT) === false || (int) $line[$key] < 0 || (int) $line[$key] > 10000) {
                    $this->fail();
                }
            }
            $gross = $this->divide($price * $q, 1000, $rounding);
            $discount = $this->divide($gross * (int) $line['discount_bps'], 10000, $rounding);
            $tax = $this->divide(($gross - $discount) * (int) $line['tax_bps'], 10000, $rounding);
            $total = $gross - $discount + $tax;
            $out['lines'][] = array_merge($line, ['quantity' => $quantity, 'unit_price_rial' => $price, 'gross_rial' => $gross, 'discount_rial' => $discount, 'tax_rial' => $tax, 'total_rial' => $total]);
            $out['subtotal_rial'] += $gross;
            $out['discount_rial'] += $discount;
            $out['tax_rial'] += $tax;
            $out['total_rial'] += $total;
        }

        return $out;
    }

    private function fail(): never
    {
        throw ValidationException::withMessages(['lines' => 'اقلام، تعداد، مبلغ یا درصدها معتبر نیستند. حداکثر تعداد هر ردیف ۱۰۰۰ و قیمت واحد ۱۰۰ میلیارد ریال است.']);
    }
}
