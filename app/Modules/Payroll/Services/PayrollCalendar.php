<?php

namespace App\Modules\Payroll\Services;

use IntlCalendar;
use RuntimeException;

final class PayrollCalendar
{
    public function days(int $year, int $month): array
    {
        if ($year < 1300 || $year > 1600 || $month < 1 || $month > 12) {
            throw new RuntimeException('Invalid payroll period.');
        }
        $calendar = IntlCalendar::createInstance('Asia/Tehran', 'fa_IR@calendar=persian');
        if (! $calendar || $calendar->getType() !== 'persian') {
            throw new RuntimeException('Persian calendar support is unavailable.');
        }
        $calendar->setLenient(false);
        $calendar->clear();
        $calendar->set($year, $month - 1, 1, 12, 0, 0);
        $count = $calendar->getActualMaximum(IntlCalendar::FIELD_DATE);
        $days = [];
        for ($day = 1; $day <= $count; $day++) {
            $calendar->set(IntlCalendar::FIELD_DATE, $day);
            // ICU Sunday=1; Persian week starts Saturday.
            $weekday = (int) $calendar->get(IntlCalendar::FIELD_DAY_OF_WEEK) % 7;
            $days[] = ['day' => $day, 'weekday' => $weekday, 'date' => sprintf('%04d/%02d/%02d', $year, $month, $day)];
        }

        return $days;
    }
}
