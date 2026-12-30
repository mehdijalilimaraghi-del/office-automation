<?php

namespace App\Modules\Payroll\Services;

use App\Models\User;
use App\Modules\Payroll\Models\PayrollEntry;
use Illuminate\Support\Collection;

final class MonthlyAttendance
{
    /** Monthly workdays may be recorded in salary data before daily attendance is entered. */
    public function peopleForMonth(int $year, int $month): Collection
    {
        $ids = PayrollEntry::where('year', $year)->where('month', $month)
            ->whereIn('kind', ['attendance', 'salary', 'summary'])->get()
            ->filter(function (PayrollEntry $entry) {
                $payload = $entry->payload ?? [];

                return match ($entry->kind) {
                    'attendance' => $entry->day >= 1 && $entry->day <= 31 && collect(['Enter', 'Left', 'Leave', 'Home'])
                        ->contains(fn ($key) => isset($payload[$key]) && trim((string) $payload[$key]) !== ''),
                    'salary' => $entry->day === 0 && (int) ($payload['Karkard'] ?? 0) > 0,
                    'summary' => $entry->day === 0 && collect(['OverTime', 'UnderTime', 'Leave', 'Mission'])
                        ->contains(fn ($key) => (int) ($payload[$key] ?? 0) > 0),
                    default => false,
                };
            })->pluck('user_id')->unique();

        return User::whereIn('id', $ids)->orderBy('name')->get(['id', 'name']);
    }
}
