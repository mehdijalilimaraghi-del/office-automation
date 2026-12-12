<?php

namespace App\Modules\Operations\Services;

use App\Modules\Operations\Models\InventoryItem;
use App\Modules\Operations\Models\Warehouse;
use App\Modules\Sales\Services\SalesCalculator;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class RequestPayload
{
    public function validate(string $kind, array $input): array
    {
        if ($kind === 'purchase_order') {
            return app(ProcurementService::class)->validateOrder($input);
        }
        $rules = match ($kind) {
            'personnel' => ['subject' => 'required|in:employment_letter,record_correction,other', 'description' => 'required|string|max:10000'],
            'leave' => ['policy_id' => 'required|integer|exists:hr_leave_policies,id', 'starts_at' => 'required|date_format:Y-m-d\TH:i:s', 'ends_at' => 'required|date_format:Y-m-d\TH:i:s', 'requested_minutes' => 'required|integer|min:1|max:100000', 'reason' => 'nullable|string|max:2000'],
            'purchase' => ['currency' => 'required|in:IRR,IRT', 'items' => 'required|array|min:1|max:100', 'items.*.name' => 'required|string|max:255', 'items.*.quantity' => 'required|string|regex:/\A[0-9]{1,4}(?:\.[0-9]{1,3})?\z/', 'items.*.unit_price' => 'required|string|max:20', 'description' => 'nullable|string|max:10000'],
            'stock' => ['warehouse_id' => 'required|integer|exists:inventory_warehouses,id', 'items' => 'required|array|min:1|max:100', 'items.*.item_id' => 'required|integer|distinct|exists:inventory_items,id', 'items.*.quantity' => 'required|string|regex:/\A[0-9]{1,9}(?:\.[0-9]{1,3})?\z/', 'description' => 'nullable|string|max:10000'],
            'asset' => ['description' => 'required|string|max:10000', 'asset_category_id' => 'required|integer|exists:asset_categories,id'],
            'maintenance' => ['asset_id' => 'required|integer|exists:organization_assets,id', 'description' => 'required|string|max:10000'],
            default => throw ValidationException::withMessages(['kind' => 'نوع درخواست نامعتبر است.'])
        };
        $v = Validator::make($input, $rules)->validate();
        if ($kind === 'leave') {
            $start = CarbonImmutable::createFromFormat('Y-m-d\TH:i:s', $v['starts_at'], 'Asia/Tehran');
            $end = CarbonImmutable::createFromFormat('Y-m-d\TH:i:s', $v['ends_at'], 'Asia/Tehran');
            if ($end <= $start || $start->diffInDays($end, true) > 60 || $v['requested_minutes'] > $start->diffInMinutes($end, true)) {
                throw ValidationException::withMessages(['payload.ends_at' => 'بازهٔ مرخصی یا مدت درخواستی معتبر نیست.']);
            }
        }
        if ($kind === 'purchase') {
            $rows = array_map(fn ($line) => ['name' => $line['name'], 'quantity' => $line['quantity'], 'unit_price' => $line['unit_price'], 'discount_bps' => 0, 'tax_bps' => 0], $v['items']);
            $totals = app(SalesCalculator::class)->calculate($rows, $v['currency'], 'half_up');
            $v['estimated_total_rial'] = (string) $totals['total_rial'];
        }
        if ($kind === 'stock') {
            if (! Warehouse::whereKey($v['warehouse_id'])->where('is_active', true)->exists()) {
                throw ValidationException::withMessages(['payload.warehouse_id' => 'انبار انتخاب‌شده فعال نیست.']);
            }
            if (InventoryItem::whereIn('id', array_column($v['items'], 'item_id'))->where('is_active', true)->count() !== count($v['items'])) {
                throw ValidationException::withMessages(['payload.items' => 'یکی از کالاها فعال نیست.']);
            }
            foreach ($v['items'] as $line) {
                if (! preg_match('/[1-9]/', $line['quantity'])) {
                    throw ValidationException::withMessages(['payload.items' => 'مقدار کالا باید مثبت باشد.']);
                }
            }
        }

        return $v;
    }
}
