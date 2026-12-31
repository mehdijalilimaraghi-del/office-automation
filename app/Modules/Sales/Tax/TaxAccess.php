<?php

namespace App\Modules\Sales\Tax;

use App\Models\User;
use App\Modules\Sales\Models\TaxProfile;
use App\Shared\Support\RequestSchema;

final class TaxAccess
{
    public function allowed(User $user, string $operation): bool
    {
        if (! $user->isActive() || ! in_array($operation, ['send', 'inquire'], true) || ! RequestSchema::hasTable('sales_tax_profiles')) {
            return false;
        }
        $p = TaxProfile::find(1);

        return $p && in_array($user->id, $operation === 'send' ? $p->sender_ids : array_values(array_unique(array_merge($p->sender_ids, $p->inquirer_ids))), true);
    }
}
