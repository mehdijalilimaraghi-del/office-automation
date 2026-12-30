<?php

namespace App\Modules\Payroll\Services;

use App\Core\Settings\Services\SystemSettingsService;
use App\Models\User;
use App\Modules\Payroll\Models\PayrollEntry;

/** Capture available print fields when publishing, alongside the immutable amounts. */
final class PayslipPrintDetails
{
    public function capture(User $user, int $year, int $month): array
    {
        $profile = $user->profile;
        $position = $user->positions()->wherePivot('is_active', true)->wherePivot('is_primary', true)->first();
        $entries = PayrollEntry::where('user_id', $user->id)->where('year', $year)->where('month', $month)
            ->whereIn('kind', ['salary', 'summary'])->get();
        $summary = $entries->firstWhere('kind', 'summary')?->payload ?? [];
        $salary = $entries->firstWhere('kind', 'salary')?->payload ?? [];
        $organization = app(SystemSettingsService::class)->get(['organization.name' => null]);

        return [
            'organization' => $organization['organization.name'],
            'first_name' => $profile?->first_name,
            'last_name' => $profile?->last_name,
            'employee_code' => $profile?->employee_code,
            'national_id' => $profile?->national_id,
            'position' => $position?->name,
            'salary_type' => isset($salary['Type']) ? (int) $salary['Type'] : null,
            'overtime_minutes' => $summary['OverTime'] ?? null,
            'shortfall_minutes' => $summary['UnderTime'] ?? null,
            'mission_days' => $summary['Mission'] ?? null,
            'month_days' => count(app(PayrollCalendar::class)->days($year, $month)),
        ];
    }
}
