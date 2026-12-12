<?php

namespace App\Modules\Operations\Services;

use App\Models\User;
use App\Modules\Notifications\Services\ReminderDeliveryService;
use App\Modules\Operations\Models\BusinessRequest;
use App\Modules\Operations\Models\OperationsNotice;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

final class OperationsNotices
{
    public function queue(User $u, BusinessRequest $r, string $action, string $title): void
    {
        $key = hash('sha256', 'operations:'.$r->id.':'.$r->generation.':'.$r->revision.':'.$u->id.':'.$action);
        OperationsNotice::firstOrCreate(['delivery_key' => $key], ['request_id' => $r->id, 'recipient_id' => $u->id, 'payload' => ['type' => 'operations_request', 'title' => $title, 'message' => 'برای مشاهدهٔ جزئیات و اقدام، درخواست را باز کنید.', 'url' => route('operations.requests.show', $r, false)], 'status' => 'pending', 'created_at' => now()]);
        DB::afterCommit(function () use ($r) {
            try {
                $this->dispatch($r->id);
            } catch (\Throwable) {
                Log::warning('Operations notice delivery deferred', ['request_id' => $r->id]);
            }
        });
    }

    public function dispatch(?int $requestId = null): int
    {
        if (! Schema::hasTable('operations_notices')) {
            return 0;
        }
        $sent = 0;
        foreach (OperationsNotice::where('status', 'pending')->when($requestId, fn ($q) => $q->where('request_id', $requestId))->orderBy('id')->limit(100)->get() as $item) {
            $sent += DB::transaction(function () use ($item) {
                $n = OperationsNotice::whereKey($item->id)->lockForUpdate()->first();
                if (! $n || $n->status !== 'pending') {
                    return 0;
                }
                $u = User::find($n->recipient_id);
                $r = BusinessRequest::find($n->request_id);
                if (! $u || ! $r || ! app(OperationsAccess::class)->view($u, $r)) {
                    $n->update(['status' => 'skipped']);

                    return 0;
                }app(ReminderDeliveryService::class)->sendOnce($u, 'operations-notice:'.$n->delivery_key, $n->payload);
                $n->update(['status' => 'sent', 'sent_at' => now()]);

                return 1;
            });
        }

        return $sent;
    }
}
