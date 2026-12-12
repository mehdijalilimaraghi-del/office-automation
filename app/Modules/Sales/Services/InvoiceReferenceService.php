<?php

namespace App\Modules\Sales\Services;

use App\Modules\Sales\Models\SalesDocument;
use App\Modules\Sales\Models\TaxDispatch;
use Brick\Math\BigDecimal;
use Illuminate\Validation\ValidationException;

final class InvoiceReferenceService
{
    public const SUBJECTS = ['correction' => 2, 'cancellation' => 3, 'return' => 4];

    public const ACCEPTED = ['APPROVED', 'SYSTEMIC_APPROVED', 'NO_NEED_REACTION'];

    public function lock(int $id): SalesDocument
    {
        $hint = SalesDocument::select('id', 'invoice_root_id')->findOrFail($id);
        if ($hint->invoice_root_id && $hint->invoice_root_id !== $hint->id) {
            SalesDocument::lockForUpdate()->findOrFail($hint->invoice_root_id);
        }

        return SalesDocument::lockForUpdate()->findOrFail($id);
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['reference' => $message]);
    }

    public function root(SalesDocument $doc): int
    {
        return $doc->invoice_root_id ?? $doc->id;
    }

    private function cancelled(int $id): bool
    {
        return SalesDocument::where('reference_document_id', $id)->where('invoice_subject', 'cancellation')->whereHas('taxDispatch', fn ($q) => $q->where('status', 'registered'))->exists();
    }

    public function assertAvailable(SalesDocument $reference, string $subject, ?int $except = null): TaxDispatch
    {
        if (! isset(self::SUBJECTS[$subject]) || $reference->kind !== 'invoice' || $reference->invoice_subject === 'cancellation') {
            $this->fail('این سند نمی‌تواند مرجع صورتحساب انتخاب‌شده باشد.');
        }
        $dispatch = $reference->taxDispatch()->first();
        if (! $dispatch || $dispatch->status !== 'registered' || $dispatch->buyer_status === 'CANCELED') {
            $this->fail('مرجع باید در سامانهٔ مؤدیان ثبت شده و ابطال نشده باشد.');
        }
        $node = $reference;
        for ($depth = 0; $depth < 256; $depth++) {
            if ($this->cancelled($node->id) || $node->taxDispatch()->where('buyer_status', 'CANCELED')->exists()) {
                $this->fail('این صورتحساب یا مرجع قبلی آن ابطال شده است.');
            }
            if (! $node->reference_document_id) {
                break;
            }
            $node = SalesDocument::findOrFail($node->reference_document_id);
            if ($depth === 255) {
                $this->fail('زنجیرهٔ ارجاع نیاز به بررسی دارد.');
            }
        }
        $children = SalesDocument::where('reference_document_id', $reference->id)->whereIn('invoice_subject', ['correction', 'return'])->with('taxDispatch')->get();
        foreach ($children as $child) {
            if ($child->id === $except) {
                continue;
            }
            $state = $child->taxDispatch;
            if ($state && $state->status === 'registered' && ($state->reference_accepted_at || in_array($state->buyer_status, self::ACCEPTED, true))) {
                $this->fail('این مرجع با صورتحساب ارجاعی تأییدشده جایگزین شده است و دوباره قابل استفاده نیست.');
            }
            if ($this->cancelled($child->id)) {
                continue;
            }
            if ($state && $state->status === 'registered' && $state->buyer_status !== 'CANCELED') {
                if ($subject !== 'cancellation') {
                    $this->fail('ابتدا وضعیت صورتحساب ارجاعی قبلی را تعیین یا آن را ابطال کنید.');
                }
            }
        }
        if ($subject !== 'cancellation' && $reference->invoice_subject !== 'original' && ! in_array($dispatch->buyer_status, self::ACCEPTED, true)) {
            $this->fail('برای ارجاع دوباره به اصلاحیه یا برگشت از فروش، تأیید خریدار، تأیید سیستمی یا عدم نیاز به واکنش لازم است.');
        }
        $open = SalesDocument::where('invoice_root_id', $this->root($reference))->where('invoice_subject', '!=', 'original')->whereNotIn('status', ['withdrawn', 'superseded', 'rejected'])->when($except, fn ($q) => $q->whereKeyNot($except))->whereDoesntHave('taxDispatch', fn ($q) => $q->whereIn('status', ['registered', 'rejected', 'tax_timeout']));
        if ($open->exists()) {
            $this->fail('برای این زنجیره، پیش‌نویس یا ارسال تعیین‌تکلیف‌نشده وجود دارد؛ ابتدا همان مورد را تکمیل یا از پیش‌نویس ارسال‌نشده انصراف دهید.');
        }

        return $dispatch;
    }

    public function parent(SalesDocument $doc): SalesDocument
    {
        if (! $doc->reference_document_id || ! isset(self::SUBJECTS[$doc->invoice_subject])) {
            $this->fail('مشخصات مرجع صورتحساب کامل نیست.');
        }
        $parent = SalesDocument::findOrFail($doc->reference_document_id);
        if ($doc->invoice_root_id !== $this->root($parent)) {
            $this->fail('زنجیرهٔ مرجع صورتحساب معتبر نیست.');
        }

        return $parent;
    }

    public function rows(SalesDocument $doc, array $input, array $settings): array
    {
        $parent = $this->parent($doc);
        $result = [];
        $seen = [];
        $calculator = app(SalesCalculator::class);
        foreach ($input as $line) {
            $index = $line['reference_line'] ?? null;
            if (! is_int($index) && ! (is_string($index) && ctype_digit($index))) {
                $this->fail('ردیف مرجع هر قلم باید مشخص باشد.');
            }
            $index = (int) $index;
            if (isset($seen[$index]) || ! isset($parent->lines[$index])) {
                $this->fail('ردیف تکراری یا قلم خارج از صورتحساب مرجع مجاز نیست.');
            }
            $seen[$index] = true;
            $old = $parent->lines[$index];
            foreach (['catalog_item_id', 'kind', 'tax_service_id', 'tax_bps'] as $field) {
                if ((string) ($line[$field] ?? '') !== (string) ($old[$field] ?? '')) {
                    $this->fail('شناسهٔ کالا/خدمت، نوع قلم و نرخ مالیات مرجع قابل تغییر نیستند.');
                }
            }
            $price = $calculator->money((string) $line['unit_price'], $doc->currency);
            if ($doc->invoice_subject === 'correction' && $price !== (int) $old['unit_price_rial'] && $settings['pricing_mode'] === 'catalog' && ! $settings['allow_price_override']) {
                $this->fail('تغییر قیمت در تنظیمات فروش مجاز نیست؛ مسئول تنظیمات باید مجوز تغییر قیمت را تعیین کند.');
            }
            if ($doc->invoice_subject !== 'correction') {
                foreach (['description', 'unit', 'tax_unit_code', 'discount_bps'] as $field) {
                    if ((string) ($line[$field] ?? '') !== (string) ($old[$field] ?? '')) {
                        $this->fail('در برگشت از فروش یا ابطال، مشخصات و نرخ‌های قلم مرجع قابل تغییر نیستند.');
                    }
                }
                if ($price !== (int) $old['unit_price_rial']) {
                    $this->fail('مبلغ واحد مرجع در برگشت از فروش یا ابطال قابل تغییر نیست.');
                }
            }
            $result[] = ['reference_line' => $index, 'catalog_item_id' => $old['catalog_item_id'] ?? null, 'kind' => $old['kind'], 'description' => $line['description'], 'unit' => $line['unit'], 'tax_service_id' => $old['tax_service_id'], 'tax_unit_code' => $line['tax_unit_code'] ?? null, 'quantity' => (string) $line['quantity'], 'unit_price' => (string) $price, 'discount_bps' => (int) $line['discount_bps'], 'tax_bps' => (int) $old['tax_bps']];
        }

        return $result;
    }

    public function assertContent(SalesDocument $doc, bool $requireChange = false): void
    {
        $parent = $this->parent($doc);
        if ($doc->customer_id !== $parent->customer_id || $doc->customer_snapshot !== $parent->customer_snapshot || $doc->issuer_snapshot !== $parent->issuer_snapshot || $doc->currency !== $parent->currency || $doc->rounding !== $parent->rounding) {
            $this->fail('هویت خریدار و فروشنده، واحد مبلغ و روش گردکردن باید مطابق نسخهٔ مرجع باقی بماند.');
        }
        foreach (['invoice_type', 'buyer_type'] as $field) {
            if ((string) ($doc->tax_configuration[$field] ?? '') !== (string) ($parent->tax_configuration[$field] ?? '')) {
                $this->fail('نوع صورتحساب و نوع خریدار مرجع قابل تغییر نیستند.');
            }
        }
        $changed = count($doc->lines) !== count($parent->lines);
        foreach (['settlement', 'cash_rial'] as $field) {
            $changed = $changed || (string) ($doc->tax_configuration[$field] ?? '') !== (string) ($parent->tax_configuration[$field] ?? '');
        }
        $remaining = [];
        $decreased = count($doc->lines) < count($parent->lines);
        foreach ($doc->lines as $line) {
            $index = $line['reference_line'] ?? null;
            if ($index === null || isset($remaining[$index]) || ! isset($parent->lines[$index])) {
                $this->fail('ارتباط اقلام با ردیف مرجع معتبر نیست.');
            }
            $old = $parent->lines[$index];
            $remaining[$index] = true;
            foreach (['description', 'unit', 'tax_unit_code', 'unit_price_rial', 'discount_bps'] as $field) {
                $changed = $changed || (string) ($line[$field] ?? '') !== (string) ($old[$field] ?? '');
            }
            $changed = $changed || BigDecimal::of((string) $line['quantity'])->compareTo((string) $old['quantity']) !== 0;
            foreach (['tax_service_id', 'tax_bps'] as $field) {
                if ((string) $line[$field] !== (string) $old[$field]) {
                    $this->fail('شناسهٔ کالا/خدمت و نرخ مالیات مرجع قابل تغییر نیستند.');
                }
            }
            if ($doc->invoice_subject === 'return') {
                foreach (['unit_price_rial', 'discount_bps', 'tax_bps', 'tax_unit_code', 'unit'] as $field) {
                    if ((string) ($line[$field] ?? '') !== (string) ($old[$field] ?? '')) {
                        $this->fail('برگشت از فروش فقط با مبالغ و مشخصات قلم مرجع مجاز است.');
                    }
                }
                $comparison = BigDecimal::of((string) $line['quantity'])->compareTo((string) $old['quantity']);
                if ($comparison > 0) {
                    $this->fail('مقدار باقی‌مانده نمی‌تواند از مقدار مرجع بیشتر باشد.');
                }
                $decreased = $decreased || $comparison < 0;
            }
        }
        if ($doc->invoice_subject === 'correction' && $requireChange && ! $changed) {
            $this->fail('برای اصلاحیه، حداقل یک قلم اطلاعات مالیاتی قابل اصلاح را تغییر دهید.');
        }
        if ($doc->invoice_subject === 'return' && ! $decreased) {
            $this->fail('حداقل یک مقدار یا ردیف باید کاهش یابد؛ برگشت کامل با صورتحساب ابطالی انجام می‌شود.');
        }
        if ($doc->invoice_subject === 'cancellation') {
            if (count($doc->lines) !== count($parent->lines) || $doc->total_rial !== $parent->total_rial) {
                $this->fail('محتوای صورتحساب ابطالی باید همان تصویر ثبت‌شدهٔ مرجع باشد.');
            }
            foreach (['invoice_type', 'buyer_type', 'settlement', 'cash_rial'] as $field) {
                if ((string) ($doc->tax_configuration[$field] ?? '') !== (string) ($parent->tax_configuration[$field] ?? '')) {
                    $this->fail('مشخصات تسویهٔ ابطالی باید مطابق مرجع باشد.');
                }
            }
            foreach ($doc->lines as $position => $line) {
                $old = $parent->lines[$position];
                if ($line['reference_line'] !== $position || BigDecimal::of((string) $line['quantity'])->compareTo((string) $old['quantity']) !== 0) {
                    $this->fail('مقدار و ترتیب اقلام ابطالی باید مطابق مرجع باشد.');
                }
                foreach (['unit_price_rial', 'gross_rial', 'discount_rial', 'tax_rial', 'total_rial', 'discount_bps', 'tax_bps', 'tax_unit_code', 'unit'] as $field) {
                    if ((string) ($line[$field] ?? '') !== (string) ($old[$field] ?? '')) {
                        $this->fail('مبالغ ابطالی باید مطابق مرجع باشد.');
                    }
                }
            }
        }
    }

    public function assertReady(SalesDocument $doc, ?\DateTimeInterface $at = null): ?TaxDispatch
    {
        if ($doc->invoice_subject === 'original') {
            if ($doc->reference_document_id || $doc->invoice_root_id) {
                $this->fail('صورتحساب اصلی نباید مرجع مالیاتی داشته باشد.');
            }

            return null;
        }
        $parent = $this->parent($doc);
        $dispatch = $this->assertAvailable($parent, $doc->invoice_subject, $doc->id);
        $this->assertContent($doc, true);
        if ($at && $dispatch->issued_at && $at < $dispatch->issued_at) {
            $this->fail('زمان صدور نمی‌تواند قبل از صورتحساب مرجع باشد.');
        }

        return $dispatch;
    }

    public function effect(SalesDocument $doc): array
    {
        $dispatch = $doc->relationLoaded('taxDispatch') ? $doc->taxDispatch : $doc->taxDispatch()->first();
        if (! $dispatch || $dispatch->status !== 'registered') {
            return ['state' => 'unregistered', 'label' => 'ثبت موفق مالیاتی هنوز تأیید نشده است.'];
        }
        if ($doc->invoice_subject === 'cancellation') {
            return ['state' => 'cancellation', 'label' => 'این سند، صورتحساب ابطال مرجع است.'];
        }
        $node = $doc;
        for ($depth = 0; $depth < 256; $depth++) {
            if ($this->cancelled($node->id) || $node->taxDispatch()->where('buyer_status', 'CANCELED')->exists()) {
                return ['state' => 'cancelled', 'label' => 'این صورتحساب ابطال شده است؛ نمایش اقلام فقط برای حفظ سابقه است.'];
            }
            if (! $node->reference_document_id) {
                break;
            }$node = SalesDocument::findOrFail($node->reference_document_id);
        }
        $replaced = SalesDocument::where('reference_document_id', $doc->id)->whereIn('invoice_subject', ['correction', 'return'])->whereHas('taxDispatch', fn ($q) => $q->where('status', 'registered')->where(fn ($q) => $q->whereNotNull('reference_accepted_at')->orWhereIn('buyer_status', self::ACCEPTED)))->exists();
        if ($replaced) {
            return ['state' => 'replaced', 'label' => 'این نسخه با صورتحساب ارجاعی تأییدشده جایگزین شده است؛ فقط برای سابقه نمایش داده می‌شود.'];
        }

        return ['state' => 'registered', 'label' => 'ثبت مالیاتی انجام شده است؛ وضعیت واکنش خریدار جداگانه پیگیری می‌شود.'];
    }

    public function options(SalesDocument $doc): array
    {
        $options = [];
        foreach (array_keys(self::SUBJECTS) as $subject) {
            try {
                $this->assertAvailable($doc, $subject);
                $options[$subject] = ['allowed' => true, 'reason' => null];
            } catch (ValidationException $e) {
                $options[$subject] = ['allowed' => false, 'reason' => collect($e->errors())->flatten()->first()];
            }
        }

        return $options;
    }
}
