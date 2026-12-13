<?php

namespace App\Modules\Intelligence\Services;

use App\Modules\Intelligence\Contracts\DnsResolver;

final class SystemDnsResolver implements DnsResolver
{
    public function addresses(string $host): array
    {
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return [$host];
        }$v4 = gethostbynamel($host) ?: [];
        $v6 = [];
        if (! $v4) {
            foreach (dns_get_record($host, DNS_AAAA) ?: [] as $record) {
                if (isset($record['ipv6'])) {
                    $v6[] = $record['ipv6'];
                }
            }
        }

        return array_values(array_unique(array_merge($v4, $v6)));
    }
}
