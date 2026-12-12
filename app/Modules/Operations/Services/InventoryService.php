<?php

namespace App\Modules\Operations\Services;

use App\Core\Audit\Services\AuditService;
use App\Models\User;
use App\Modules\Operations\Models\BusinessRequest;
use App\Modules\Operations\Models\InventoryItem;
use App\Modules\Operations\Models\InventoryMovement;
use App\Modules\Operations\Models\OperationsSetting;
use App\Modules\Operations\Models\Warehouse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class InventoryService
{
    public function quantity(string $value): int
    {
        if (! preg_match('/\A([0-9]{1,9})(?:\.([0-9]{1,3}))?\z/', $value, $m)) {
            throw ValidationException::withMessages(['quantity' => 'مقدار باید عدد مثبت با حداکثر سه رقم اعشار باشد.']);
        }
        $n = (int) $m[1] * 1000 + (int) str_pad($m[2] ?? '', 3, '0');
        if ($n <= 0) {
            throw ValidationException::withMessages(['quantity' => 'مقدار باید بزرگ‌تر از صفر باشد.']);
        }

        return $n;
    }

    private function guard(User $u): void
    {
        abort_unless(app(OperationsAccess::class)->staff($u, 'inventory'), 403);
    }

    public function post(User $u, array $data): int
    {
        $this->guard($u);

        return DB::transaction(function () use ($u, $data) {
            // One inventory control lock serializes multi-warehouse changes and first-balance creation.
            OperationsSetting::whereKey(1)->lockForUpdate()->firstOrFail();
            $this->guard($u);
            $kind = $data['kind'];
            abort_unless(in_array($kind, ['receipt', 'issue', 'transfer', 'reversal'], true), 422);
            $canonical = ['kind' => $kind, 'warehouse_id' => (int) ($data['warehouse_id'] ?? 0), 'target_warehouse_id' => (int) ($data['target_warehouse_id'] ?? 0), 'request_id' => (int) ($data['request_id'] ?? 0), 'reversal_of' => (int) ($data['reversal_of'] ?? 0), 'reason' => trim($data['reason']), 'lines' => []];
            foreach ($data['items'] ?? [] as $line) {
                $id = (int) $line['item_id'];
                if (isset($canonical['lines'][$id])) {
                    throw ValidationException::withMessages(['items' => 'کالا در یک سند تکراری است.']);
                }
                $canonical['lines'][$id] = $this->quantity((string) $line['quantity']);
            }ksort($canonical['lines']);
            $fingerprint = hash('sha256', json_encode($canonical, JSON_THROW_ON_ERROR));
            $prior = DB::table('inventory_movements')->where('request_key', $data['request_key'])->first();
            if ($prior) {
                abort_unless((int) $prior->actor_id === $u->id && hash_equals($prior->fingerprint, $fingerprint), 409, 'شناسهٔ سند قبلاً برای اقدام دیگری استفاده شده است.');

                return (int) $prior->id;
            }
            $entries = [];
            $request = null;
            $recipient = null;
            if ($kind === 'reversal') {
                $original = DB::table('inventory_movements')->where('id', $canonical['reversal_of'])->first();
                abort_unless($original && $original->kind !== 'reversal', 422);
                abort_if(DB::table('inventory_movements')->where('reversal_of', $original->id)->exists(), 409, 'این سند قبلاً برگشت خورده است.');
                foreach (DB::table('inventory_entries')->where('movement_id', $original->id)->get() as $line) {
                    $entries[] = ['balance_id' => (int) $line->balance_id, 'delta' => -(int) $line->delta_milli];
                }
                $request = $original->request_id ? BusinessRequest::whereKey($original->request_id)->lockForUpdate()->firstOrFail() : null;
                $recipient = $original->recipient_id;
            } else {
                if (! $canonical['lines']) {
                    throw ValidationException::withMessages(['items' => 'حداقل یک کالا انتخاب کنید.']);
                }
                Warehouse::where('is_active', true)->findOrFail($canonical['warehouse_id']);
                if ($kind === 'transfer') {
                    abort_if($canonical['warehouse_id'] === $canonical['target_warehouse_id'], 422, 'انبار مبدأ و مقصد باید متفاوت باشند.');
                    Warehouse::where('is_active', true)->findOrFail($canonical['target_warehouse_id']);
                }
                if ($kind === 'issue') {
                    $request = BusinessRequest::whereKey($canonical['request_id'])->lockForUpdate()->firstOrFail();
                    abort_unless($request->kind === 'stock' && $request->status === 'approved', 409, 'خروج کالا نیازمند درخواست تأییدشده و انجام‌نشده است.');
                    $payload = $request->payload;
                    abort_unless((int) $payload['warehouse_id'] === $canonical['warehouse_id'], 422);
                    $expected = [];
                    foreach ($payload['items'] as $line) {
                        $expected[(int) $line['item_id']] = $this->quantity((string) $line['quantity']);
                    }ksort($expected);
                    abort_unless($expected === $canonical['lines'], 422, 'کالاها و مقادیر باید با درخواست تأییدشده برابر باشند.');
                    $recipient = $request->requester_id;
                }
                foreach ($canonical['lines'] as $item => $milli) {
                    InventoryItem::where('is_active', true)->findOrFail($item);
                    $entries[] = ['balance_id' => $this->balance($canonical['warehouse_id'], $item), 'delta' => $kind === 'receipt' ? $milli : -$milli];
                    if ($kind === 'transfer') {
                        $entries[] = ['balance_id' => $this->balance($canonical['target_warehouse_id'], $item), 'delta' => $milli];
                    }
                }
            }
            usort($entries, fn ($a, $b) => $a['balance_id'] <=> $b['balance_id']);
            $id = DB::table('inventory_movements')->insertGetId(['request_key' => $data['request_key'], 'actor_id' => $u->id, 'request_id' => $request?->id, 'recipient_id' => $recipient, 'kind' => $kind, 'reason' => $canonical['reason'], 'fingerprint' => $fingerprint, 'reversal_of' => $kind === 'reversal' ? $canonical['reversal_of'] : null, 'created_at' => now()]);
            foreach ($entries as $entry) {
                $balance = DB::table('inventory_balances')->where('id', $entry['balance_id'])->lockForUpdate()->first();
                $next = (int) $balance->quantity_milli + $entry['delta'];
                if ($next < 0 || $next > 9000000000000000) {
                    throw ValidationException::withMessages(['items' => 'موجودی کافی نیست یا مقدار از حد مجاز عبور می‌کند.']);
                }DB::table('inventory_balances')->where('id', $balance->id)->update(['quantity_milli' => $next, 'updated_at' => now()]);
                DB::table('inventory_entries')->insert(['movement_id' => $id, 'balance_id' => $balance->id, 'delta_milli' => $entry['delta'], 'balance_after_milli' => $next, 'created_at' => now()]);
            }
            if ($request) {
                $request->update(['status' => $kind === 'reversal' ? 'approved' : 'fulfilled', 'fulfilled_at' => $kind === 'reversal' ? null : now(), 'revision' => $request->revision + 1]);
                $request->events()->create(['actor_id' => $u->id, 'generation' => $request->generation, 'action' => $kind === 'reversal' ? 'fulfillment_reversed' : 'fulfilled', 'note' => $canonical['reason'], 'created_at' => now()]);
            }
            app(AuditService::class)->record('inventory.movement.posted', InventoryMovement::findOrFail($id), null, ['movement_id' => $id, 'kind' => $kind]);

            return $id;
        });
    }

    private function balance(int $warehouse, int $item): int
    {
        $row = DB::table('inventory_balances')->where('warehouse_id', $warehouse)->where('item_id', $item)->first();

        return $row ? (int) $row->id : DB::table('inventory_balances')->insertGetId(['warehouse_id' => $warehouse, 'item_id' => $item, 'quantity_milli' => 0, 'created_at' => now(), 'updated_at' => now()]);
    }
}
