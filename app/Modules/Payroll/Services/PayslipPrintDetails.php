<?php

namespace App\Modules\Payroll\Services;

use App\Core\Settings\Services\SystemSettingsService;
use App\Models\User;
use App\Modules\Payroll\Models\LegacyRow;
use App\Modules\Payroll\Models\PayrollEntry;
use Illuminate\Support\Facades\DB;

/** Capture available print fields when publishing, alongside the immutable amounts. */
final class PayslipPrintDetails
{
    public function identity(User $user): array
    {
        $profile = $user->profile;
        $position = $user->positions()->wherePivot('is_active', true)->wherePivot('is_primary', true)->first();
        $legacyId = DB::table('payroll_employee_links')->where('user_id', $user->id)->value('legacy_employee_id');
        $legacy = $legacyId === null ? [] : (LegacyRow::where('source_table', 'Employee')
            ->where('legacy_employee_id', $legacyId)->first()?->payload ?? []);
        $saved = PayrollEntry::where('record_key', "print_profile:{$user->id}:0:0:0")->first()?->payload ?? [];
        $bank = trim((string) ($legacy['Bank Number'] ?? ''));
        $education = ['دیپلم', 'فوق دیپلم', 'لیسانس', 'فوق لیسانس', 'دکترا'];
        $gender = ['خانم', 'آقا'];

        return [
            'first_name' => $profile?->first_name ?: ($legacy['Name'] ?? null),
            'last_name' => $profile?->last_name ?: ($legacy['Last Name'] ?? null),
            'employee_code' => $profile?->employee_code ?: ($legacyId === null ? null : (string) $legacyId),
            'national_id' => $profile?->national_id ?: ($legacy['Meli'] ?? null),
            'position' => $position?->name ?: ($legacy['Post'] ?? null),
            'education' => array_key_exists('education', $saved) ? $saved['education'] : (isset($legacy['Education']) && is_numeric($legacy['Education']) ? ($education[(int) $legacy['Education']] ?? null) : null),
            'gender' => array_key_exists('gender', $saved) ? $saved['gender'] : (isset($legacy['Gender']) && is_numeric($legacy['Gender']) ? ($gender[(int) $legacy['Gender']] ?? null) : null),
            'bank_account' => array_key_exists('bank_account', $saved) ? $saved['bank_account'] : ($bank !== '' && ! preg_match('/^IR/i', $bank) ? $bank : null),
            'iban' => array_key_exists('iban', $saved) ? $saved['iban'] : (preg_match('/^IR/i', $bank) ? $bank : null),
        ];
    }

    public function capture(User $user, int $year, int $month): array
    {
        $entries = PayrollEntry::where('user_id', $user->id)->where('year', $year)->where('month', $month)
            ->whereIn('kind', ['salary', 'summary'])->get();
        $summary = $entries->firstWhere('kind', 'summary')?->payload ?? [];
        $salary = $entries->firstWhere('kind', 'salary')?->payload ?? [];
        $organization = app(SystemSettingsService::class)->get(['organization.name' => null]);

        return $this->identity($user) + [
            'organization' => $organization['organization.name'],
            'salary_type' => isset($salary['Type']) ? (int) $salary['Type'] : null,
            'overtime_minutes' => $summary['OverTime'] ?? null,
            'shortfall_minutes' => $summary['UnderTime'] ?? null,
            'mission_days' => $summary['Mission'] ?? null,
            'month_days' => count(app(PayrollCalendar::class)->days($year, $month)),
        ];
    }
}
