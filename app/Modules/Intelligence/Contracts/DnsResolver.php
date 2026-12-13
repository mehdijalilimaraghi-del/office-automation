<?php

namespace App\Modules\Intelligence\Contracts;

interface DnsResolver
{
    public function addresses(string $host): array;
}
