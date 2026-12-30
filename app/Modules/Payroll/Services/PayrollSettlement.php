<?php

namespace App\Modules\Payroll\Services;

use App\Modules\Payroll\Models\LegacyRow;
use App\Modules\Payroll\Models\PayrollEntry;

final class PayrollSettlement
{
    public function defaults(int $userId, int $year, int $month): array
    {
        $salaries = PayrollEntry::where('user_id', $userId)->where('year', $year)
            ->where('kind', 'salary')->whereBetween('month', [1, $month])->orderBy('month')->get();
        $last = $salaries->last()?->payload ?? [];
        $wage = LegacyRow::where('source_table', 'Min_wage')->get()
            ->map(fn ($row) => array_change_key_case($row->payload, CASE_LOWER))
            ->first(fn ($row) => (int) ($row['year_sh'] ?? 0) === $year);
        $monthDays = array_map(fn ($m) => count(app(PayrollCalendar::class)->days($year, $m)), range(1, 12));
        $days = array_sum($monthDays);
        $worked = (int) $salaries->sum(fn ($entry) => (int) ($entry->payload['Karkard'] ?? 0));
        $service = PayrollEntry::where('user_id', $userId)->where('kind', 'salary')
            ->where(function ($q) use ($year, $month) {
                $q->where('year', '<', $year)->orWhere(fn ($q) => $q->where('year', $year)->where('month', '<=', $month));
            })->get()->sum(fn ($entry) => (int) ($entry->payload['Karkard'] ?? 0));
        $summaries = PayrollEntry::where('user_id', $userId)->where('year', $year)
            ->where('kind', 'summary')->whereBetween('month', [1, $month])->get()->keyBy('month');
        $accrual = $year > 1404 ? 2.1667 : ($year > 1402 ? 2.334 : ($year > 1401 ? 2.17 : 2.5));
        $leave = 0.0;
        $leaveKnown = false;
        foreach ($salaries as $salary) {
            $payload = $salary->payload;
            if ((int) ($payload['Type'] ?? 0) !== 3) {
                continue;
            }
            $summary = $summaries->get($salary->month)?->payload;
            $workedInMonth = (int) ($payload['Karkard'] ?? 0);
            if (! isset($summary['Leave']) || $workedInMonth > $monthDays[$salary->month - 1]) {
                $leaveKnown = false;
                break;
            }
            $leaveKnown = true;
            $leave += $accrual * $workedInMonth / $monthDays[$salary->month - 1] - (float) $summary['Leave'];
        }

        return ['daily' => (int) ($last['Base'] ?? 0) + (int) ($last['Sanavat'] ?? 0),
            'bonus_daily' => (int) ($last['Base'] ?? 0), 'minimum_daily' => (int) ($wage['amount'] ?? 0),
            'year_days' => $days, 'worked_days' => $worked, 'service_days' => (int) $service,
            'leave_days' => $leaveKnown && $leave >= 0 ? round($leave, 2) : null,
            'paid_bonus' => 0, 'paid_severance' => 0, 'paid_leave' => 0];
    }

    /** Reviewable estimate. Service and leave balances must be confirmed by payroll staff. */
    public function calculate(array $v, int $yearDays): array
    {
        $bonus = (int) round(min(60 * $v['bonus_daily'], 90 * $v['minimum_daily']) * $v['worked_days'] / $yearDays);
        $severance = (int) round(30 * $v['daily'] * $v['service_days'] / $yearDays);
        $leave = (int) round($v['daily'] * $v['leave_days']);
        $remaining = [
            'bonus' => max(0, $bonus - (int) $v['paid_bonus']),
            'severance' => max(0, $severance - (int) $v['paid_severance']),
            'leave' => max(0, $leave - (int) $v['paid_leave']),
        ];

        return ['gross' => compact('bonus', 'severance', 'leave'), 'remaining' => $remaining,
            'total' => array_sum($remaining), 'year_days' => $yearDays,
            'overpaid' => $v['paid_bonus'] > $bonus || $v['paid_severance'] > $severance || $v['paid_leave'] > $leave];
    }
}
