<?php

namespace App\Modules\Payroll\Services;

use App\Models\User;
use App\Modules\Payroll\Models\PayrollEntry;
use App\Modules\Payroll\Models\Payslip;

final class PayslipPrintData
{
    /** Values recorded in the salary calculation, in rials. */
    public function insurance(int $userId, int $year, int $month): ?array
    {
        $salary = PayrollEntry::where('record_key', "salary:$userId:$year:$month:0")->first()?->payload;
        if (! $salary || (int) ($salary['Type'] ?? 0) === 5 || ! isset($salary['BimeDastmozd'], $salary['KarkardBime'])
            || (int) $salary['KarkardBime'] > 31 || (int) ($salary['Karkard'] ?? 0) > 31) {
            return null;
        }
        $n = fn (string $key) => max(0, (int) ($salary[$key] ?? 0));
        $base = $n('BimeDastmozd') * $n('KarkardBime') + $n('BimeMazaya');
        $income = [
            'base' => max(0, $n('BimeDastmozd') - $n('Sanavat')) * $n('KarkardBime'),
            'housing' => $n('Maskan'), 'food' => $n('Bon'),
            'marriage' => $n('Marriage'), 'children' => $n('Children'),
            'seniority' => $n('Type') === 4 ? 0 : $n('Sanavat') * $n('Karkard'),
        ];

        return ['income' => $income, 'days' => $n('KarkardBime'), 'employee_insurance' => intdiv($base * 7 + 99, 100)];
    }

    public function allocation(Payslip $slip): array
    {
        $net = max(0, (int) ($slip->snapshot['net'] ?? 0));
        $entry = PayrollEntry::where('record_key', "allocation:{$slip->user_id}:{$slip->year}:{$slip->month}:0")->first();
        $saved = $entry?->payload;
        if ($saved && isset($saved['company']) && $saved['company'] >= 0 && $saved['company'] <= $net) {
            $company = (int) $saved['company'];
        } else {
            $insurance = $slip->snapshot['insurance_print'] ?? $this->insurance($slip->user_id, $slip->year, $slip->month);
            $company = min($net, (int) ceil(($insurance['employee_insurance'] ?? 0) * 93 / 7));
        }

        return ['company' => $company, 'personal' => $net - $company, 'confirmed' => $saved !== null,
            'revision' => $entry?->revision ?? 0];
    }

    public function slip(Payslip $slip): array
    {
        $snapshot = $slip->snapshot;
        $details = $snapshot['print_details'] ?? [];
        // Older published slips lack these display fields. Resolve only the explicitly linked employee.
        $user = User::find($slip->user_id);
        if ($user) {
            foreach (app(PayslipPrintDetails::class)->identity($user) as $key => $value) {
                if (! isset($details[$key]) || $details[$key] === '') {
                    $details[$key] = $value;
                }
            }
            $profile = PayrollEntry::where('record_key', "print_profile:{$user->id}:0:0:0")->first()?->payload ?? [];
            foreach (['education', 'gender', 'bank_account', 'iban'] as $field) {
                if (array_key_exists($field, $profile)) {
                    $details[$field] = $profile[$field];
                }
            }
        }
        $snapshot['print_details'] = $details;
        $snapshot['insurance_print'] ??= $this->insurance($slip->user_id, $slip->year, $slip->month);
        $snapshot['allocation'] = $this->allocation($slip);

        return $snapshot;
    }
}
