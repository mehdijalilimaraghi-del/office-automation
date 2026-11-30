<?php

declare(strict_types=1);

namespace App\Modules\Telephony\Services;

use App\Core\Settings\Services\SystemSettingsService;

final class FaxConfigurationService
{
    public function settings(): array
    {
        $value = app(SystemSettingsService::class)->get(['telephony.fax' => null])['telephony.fax'];

        return ($value ? json_decode($value, true, flags: JSON_THROW_ON_ERROR) : []) + [
            'enabled' => false, 'number' => '9195', 'auto_detect' => false,
            'ident' => '', 'header' => 'Office Automation', 'max_seconds' => 600,
        ];
    }
}
