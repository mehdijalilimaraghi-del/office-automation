<?php

namespace App\Modules\Payroll\Services;

use App\Models\User;
use App\Modules\Payroll\Models\PayrollEntry;
use Illuminate\Support\Collection;

final class MonthlyAttendance
{
    /** Recorded days only. Empty rows left after clearing a day do not add a person to the roster. */
    public function records(int $year, int $month): Collection
    {
        return PayrollEntry::where('year', $year)->where('month', $month)
            ->where('kind', 'attendance')->where('day', '>', 0)->where('day', '<=', 31)
            ->orderBy('user_id')->orderBy('day')->get()
            ->filter(function (PayrollEntry $entry) {
                $payload = $entry->payload ?? [];

                return collect(['Enter', 'Left', 'Leave', 'Home'])->contains(
                    fn ($key) => isset($payload[$key]) && trim((string) $payload[$key]) !== ''
                );
            })->values();
    }

    public function people(Collection $records): Collection
    {
        // Historical employees remain visible in reports even if their account is now inactive.
        return User::whereIn('id', $records->pluck('user_id')->unique())->orderBy('name')->get(['id', 'name']);
    }
}
