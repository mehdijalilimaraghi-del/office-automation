<?php

namespace App\Modules\Payroll\Services;

final class PayrollWorkSchedule
{
    /** Weekdays start on Saturday (0); configured holidays always take precedence. */
    public function shift(object $settings, int $weekday, bool $holiday): ?array
    {
        if ($holiday || $weekday < 0 || $weekday > 5 || ($weekday === 5 && (int) $settings->workweek_days !== 6)) {
            return null;
        }

        if ($weekday === 5) {
            return ['start' => $settings->thursday_start, 'end' => $settings->thursday_end, 'lunch' => $settings->thursday_lunch];
        }

        return ['start' => $settings->shift_start, 'end' => $settings->shift_end, 'lunch' => $settings->lunch_minutes];
    }

    public function valid(?array $shift): bool
    {
        if ($shift === null || in_array(null, $shift, true)) {
            return false;
        }

        [$start, $end, $lunch] = array_map('intval', [$shift['start'], $shift['end'], $shift['lunch']]);

        return $start >= 0 && $start < 1440 && $end <= 1440 && $end > $start && $lunch >= 0 && $lunch < $end - $start;
    }
}
