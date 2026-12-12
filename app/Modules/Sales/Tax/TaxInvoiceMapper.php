<?php

namespace App\Modules\Sales\Tax;

use App\Modules\Sales\Models\SalesDocument;
use App\Modules\Sales\Services\InvoiceReferenceService;
use App\Modules\Sales\Services\SalesCalculator;
use Brick\Math\BigInteger;
use Brick\Math\RoundingMode;
use Illuminate\Validation\ValidationException;

final class TaxInvoiceMapper
{
    public function map(SalesDocument $doc, string $memory, int $serial, \DateTimeInterface $issuedAt): array
    {
        if ($doc->kind !== 'invoice' || $doc->status !== 'approved') {
            $this->fail('فقط فاکتور دارای تأیید نهایی قابل ارسال مالیاتی است.');
        }
        $reference = app(InvoiceReferenceService::class)->assertReady($doc, $issuedAt);
        if ($doc->invoice_subject === 'cancellation') {
            return ['header' => ['taxid' => app(TaxIdentifier::class)->generate($memory, $serial, $issuedAt), 'indatim' => $issuedAt->getTimestamp() * 1000 + (int) $issuedAt->format('v'), 'inno' => strtoupper(str_pad(dechex($serial), 10, '0', STR_PAD_LEFT)), 'ins' => 3, 'tins' => (string) $doc->issuer_snapshot['economic_code'], 'irtaxid' => $reference->tax_id], 'body' => [], 'payments' => []];
        }
        $meta = $doc->tax_configuration ?? [];
        $type = (int) ($meta['invoice_type'] ?? 0);
        $method = (int) ($meta['settlement'] ?? 0);
        if (! in_array($type, [1, 2], true) || ! in_array($method, [1, 2, 3], true) || ($type === 2 && $method !== 1)) {
            $this->fail('نوع صورتحساب و روش تسویه را در پیش‌نویس فاکتور مشخص کنید؛ نوع دوم نقدی است.');
        }
        $seller = (string) ($doc->issuer_snapshot['economic_code'] ?? '');
        if (! preg_match('/\A(?:[0-9]{11}|[0-9]{14})\z/', $seller)) {
            $this->fail('شمارهٔ اقتصادی فروشنده باید در اطلاعات سازمان ثبت و در نسخهٔ فاکتور لحاظ شود.');
        }
        $net = $doc->subtotal_rial - $doc->discount_rial;
        if ($net <= 0) {
            $this->fail('مبلغ خالص صورتحساب برای این مسیر ارسال باید مثبت باشد.');
        }
        $verified = app(SalesCalculator::class)->calculate(array_map(fn ($line) => array_merge($line, ['unit_price' => (string) $line['unit_price_rial']]), $doc->lines), 'IRR', $doc->rounding);
        foreach (['subtotal_rial', 'discount_rial', 'tax_rial', 'total_rial'] as $field) {
            if ($verified[$field] !== $doc->$field) {
                $this->fail('جمع مبالغ با اقلام نسخهٔ تأییدشده سازگار نیست.');
            }
        }
        $cash = $method === 1 ? $net : ($method === 2 ? 0 : (int) ($meta['cash_rial'] ?? -1));
        if ($cash < 0 || $cash > $net || ($method === 3 && ($cash === 0 || $cash === $net))) {
            $this->fail('مبلغ پرداخت نقدی با روش تسویه و جمع فاکتور سازگار نیست.');
        }
        $header = ['taxid' => app(TaxIdentifier::class)->generate($memory, $serial, $issuedAt), 'indatim' => $issuedAt->getTimestamp() * 1000 + (int) $issuedAt->format('v'), 'inty' => $type, 'inno' => strtoupper(str_pad(dechex($serial), 10, '0', STR_PAD_LEFT)), 'inp' => 1, 'ins' => InvoiceReferenceService::SUBJECTS[$doc->invoice_subject] ?? 1, 'tins' => $seller, 'tprdis' => $doc->subtotal_rial, 'tdis' => $doc->discount_rial, 'tadis' => $doc->subtotal_rial - $doc->discount_rial, 'tvam' => $doc->tax_rial, 'todam' => 0, 'tbill' => $doc->total_rial, 'setm' => $method, 'cap' => $cash, 'insp' => $net - $cash];
        if ($reference) {
            $header['irtaxid'] = $reference->tax_id;
        }
        if ($type === 1 && ! $reference) {
            $buyer = $doc->customer_snapshot;
            $buyerType = (int) ($meta['buyer_type'] ?? 0);
            $national = (string) ($buyer['national_id'] ?? '');
            $economic = (string) ($buyer['economic_code'] ?? '');
            if (! in_array($buyerType, [1, 2, 3, 4], true)) {
                $this->fail('نوع شخص خریدار را مشخص کنید.');
            }
            $length = [1 => 10, 2 => 11, 3 => 11, 4 => 12][$buyerType];
            if ($national !== '' && ! preg_match('/\A[0-9]{'.$length.'}\z/', $national)) {
                $this->fail('شناسهٔ خریدار با نوع شخص او سازگار نیست.');
            }
            if ($economic !== '' && ! preg_match('/\A(?:[0-9]{11}|[0-9]{14})\z/', $economic)) {
                $this->fail('شمارهٔ اقتصادی خریدار معتبر نیست.');
            }
            if ($national === '' && $economic === '') {
                $this->fail('برای صورتحساب نوع اول، شناسه یا شمارهٔ اقتصادی خریدار را ثبت کنید.');
            }
            $header['tob'] = $buyerType;
            if ($national !== '') {
                $header['bid'] = $national;
            }if ($economic !== '') {
                $header['tinb'] = $economic;
            }
            if (! empty($buyer['postal_code'])) {
                if (! preg_match('/\A[0-9]{10}\z/', $buyer['postal_code'])) {
                    $this->fail('کد پستی خریدار باید ده‌رقمی باشد.');
                }$header['bpc'] = $buyer['postal_code'];
            }
        }
        $body = [];
        foreach ($doc->lines as $i => $line) {
            foreach (['unit_price_rial', 'gross_rial', 'discount_rial', 'tax_rial', 'total_rial'] as $field) {
                if ((int) $line[$field] !== $verified['lines'][$i][$field]) {
                    $this->fail('مبلغ ردیف با نسخهٔ تأییدشده سازگار نیست.');
                }
            }
            if (! preg_match('/\A[0-9]{13}\z/', (string) ($line['tax_service_id'] ?? ''))) {
                $this->fail('شناسهٔ سیزده‌رقمی کالا/خدمت در ردیف '.($i + 1).' ثبت نشده است.');
            }
            if (! preg_match('/\A[0-9]{1,8}\z/', (string) ($line['tax_unit_code'] ?? ''))) {
                $this->fail('کد واحد اندازه‌گیری مالیاتی در ردیف '.($i + 1).' ثبت نشده است.');
            }
            if ((int) $line['unit_price_rial'] <= 0) {
                $this->fail('مبلغ واحد اقلام مالیاتی باید بیشتر از صفر باشد.');
            }
            $body[] = ['sstid' => $line['tax_service_id'], 'sstt' => $line['description'], 'am' => (float) $line['quantity'], 'mu' => $line['tax_unit_code'], 'fee' => (int) $line['unit_price_rial'], 'prdis' => (int) $line['gross_rial'], 'dis' => (int) $line['discount_rial'], 'adis' => (int) $line['gross_rial'] - (int) $line['discount_rial'], 'vra' => (int) $line['tax_bps'] / 100, 'vam' => (int) $line['tax_rial'], 'cop' => $this->share((int) $line['total_rial'], $cash, $net, $doc->rounding), 'vop' => $this->share((int) $line['tax_rial'], $cash, $net, $doc->rounding), 'tsstam' => (int) $line['total_rial']];
        }
        if (! $body) {
            $this->fail('فاکتور باید حداقل یک ردیف داشته باشد.');
        }
        $header['tvop'] = array_sum(array_column($body, 'vop'));

        return ['header' => $header, 'body' => $body, 'payments' => []];
    }

    private function share(int $amount, int $cash, int $net, string $rounding): int
    {
        return BigInteger::of($amount)->multipliedBy($cash)->dividedBy($net, $rounding === 'half_up' ? RoundingMode::HALF_UP : RoundingMode::DOWN)->toInt();
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['tax' => $message]);
    }
}
