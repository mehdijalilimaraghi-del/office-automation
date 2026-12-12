<?php

namespace App\Modules\Operations\Services;

use App\Models\User;
use App\Modules\Operations\Models\BusinessRequest;

final class RequestEffects
{
    public function submitted(BusinessRequest $r, User $u): void
    {
        if ($r->kind === 'leave') {
            app(LeaveService::class)->reserve($r, $u);
        }
    }

    public function approved(BusinessRequest $r, User $u): void
    {
        if ($r->kind === 'leave') {
            app(LeaveService::class)->approve($r, $u);
        }
        if ($r->kind === 'purchase_order') {
            app(ProcurementService::class)->approved($r, $u);
        }
    }

    public function released(BusinessRequest $r, User $u): void
    {
        if ($r->kind === 'leave') {
            app(LeaveService::class)->release($r, $u);
        }
        if ($r->kind === 'purchase_order') {
            app(ProcurementService::class)->released($r);
        }
    }
}
