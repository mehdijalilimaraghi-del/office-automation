<?php

namespace App\Modules\Payroll\Services;

use App\Modules\Payroll\Models\PayrollEntry;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Reproduces the legacy preview rules. Publication requires explicit review. */
final class PayrollCalculator
{
    private function minutes(mixed $value): int
    {
        if (is_numeric($value)) {
            return max(0, (int) $value);
        }
        if (! preg_match('/^(\d{1,4}):(\d{2})$/', (string) $value, $m) || (int) $m[2] > 59) {
            return 0;
        }

        return (int) $m[1] * 60 + (int) $m[2];
    }

    public function preview(int $user, int $year, int $month): array
    {
        $entries = PayrollEntry::where('user_id', $user)->where('year', $year)->where('month', $month)->get();
        $salary = $entries->firstWhere('kind', 'salary')?->payload;
        $summary = $entries->firstWhere('kind', 'summary')?->payload ?? [];
        if (! $salary || ! in_array((int) ($salary['Type'] ?? 0), [1, 2, 3, 4, 5], true)) {
            throw ValidationException::withMessages(['salary' => 'اطلاعات حقوق این ماه ثبت نشده است.']);
        }
        $n = fn (string $key) => max(0, (int) ($salary[$key] ?? 0));
        $kind = $n('Type');
        $days = $n('Karkard');
        if ($days > 31 || $n('KarkardBime') > 31) {
            throw ValidationException::withMessages(['salary' => 'روزهای کارکرد و بیمه نمی‌توانند بیشتر از ۳۱ روز باشند.']);
        }
        $base = $n('Base') * $days;
        $seniority = $kind === 4 ? 0 : $n('Sanavat') * $days;
        $overtime = $this->minutes($summary['OverTime'] ?? 0);
        $under = $this->minutes($summary['UnderTime'] ?? 0);
        $insuranceBase = $n('BimeDastmozd') * $n('KarkardBime') + $n('BimeMazaya');
        $employeeInsurance = intdiv($insuranceBase * 7 + 99, 100);
        $companyInsurance = intdiv($insuranceBase * 23 + 99, 100);
        $insurance = match ($kind) {
            1 => (int) ceil($companyInsurance * (1 - min($overtime / 60, 176) / 176)) + $employeeInsurance,
            2 => $companyInsurance + $employeeInsurance,
            5 => 0,
            default => $employeeInsurance,
        };
        $daily = $n('Base') + $n('Sanavat') + ($year <= 1402 ? ($n('Maskan') + $n('Bon')) / 30 : 0);
        $rate = $kind === 3 ? ceil($daily * ($year > 1401 ? .19 : .175)) : ($kind === 4 ? $n('Saati') : 0);
        $extra = (int) ceil($overtime * $rate / 60);
        $short = (int) ceil($year > 1401 ? $under * $daily / (60 * 7.33) : $under * $rate / 60);
        $mission = (int) ceil(max(0, (int) ($summary['Mission'] ?? 0)) * $n('Base'));
        $taxable = $insurance / .07;
        $tax = 0;
        $warnings = $entries->contains('kind', 'summary') ? [] : ['خلاصه کارکرد این دوره ثبت نشده است.'];
        $bracket = DB::table('payroll_tax_brackets')->where('year', $year)
            ->where('lower_amount', '<=', (int) floor($taxable))->where(fn ($q) => $q->whereNull('upper_amount')->orWhere('upper_amount', '>', (int) floor($taxable)))->orderBy('level')->first();
        if (! $bracket) {
            $warnings[] = 'پله مالیاتی متناظر پیدا نشد؛ انتشار تا بررسی متوقف است.';
        } elseif ($bracket) {
            $tax = (int) round(($taxable - (int) $bracket->lower_amount) * (int) $bracket->percent / 100 + (int) $bracket->previous_tax);
        }
        $loan = (int) $entries->where('kind', 'loan')->sum(fn ($e) => (int) ($e->payload['Amount'] ?? 0));
        $paid = (int) $entries->where('kind', 'payment')->sum(fn ($e) => (int) ($e->payload['Amount'] ?? 0));
        $gross = $base + $seniority + $n('Maskan') + $n('Bon') + $n('RoundTrip') + $n('Marriage') + $n('Children') + $n('Reward') + $extra + $mission;
        $deductions = $loan + $short + $insurance + $tax + $n('BimeTakmili');

        return ['days' => $days, 'base' => $base, 'seniority' => $seniority, 'housing' => $n('Maskan'), 'food' => $n('Bon'),
            'transport' => $n('RoundTrip'), 'marriage' => $n('Marriage'), 'children' => $n('Children'), 'reward' => $n('Reward'),
            'overtime' => $extra, 'mission' => $mission, 'insurance' => $insurance, 'tax' => $tax, 'loan' => $loan,
            'shortfall' => $short, 'supplementary' => $n('BimeTakmili'), 'gross' => $gross, 'deductions' => $deductions,
            'net' => $gross - $deductions, 'paid' => $paid, 'warnings' => $warnings];
    }
}
