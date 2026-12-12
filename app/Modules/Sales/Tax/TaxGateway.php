<?php

namespace App\Modules\Sales\Tax;

use App\Modules\Sales\Models\TaxProfile;

interface TaxGateway
{
    public function submit(TaxProfile $p, string $uid, array $invoice): array;

    public function inquiry(TaxProfile $p, string $uid, \DateTimeInterface $start, \DateTimeInterface $end): array;

    public function buyerStatus(TaxProfile $p, string $taxId): array;
}
