<?php

namespace App\Modules\Payroll\Services;

use App\Core\Audit\Services\AuditService;
use App\Models\User;
use App\Modules\Payroll\Models\LegacyRow;
use App\Modules\Payroll\Models\PayrollEntry;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class LegacyPayrollLinker
{
    public function link(User $actor, int $legacyId, User $user): void
    {
        abort_unless(app(PayrollAccess::class)->staff($actor), 403);
        abort_unless($user->isActive() && $user->departments()->where('departments.is_active', true)->exists(), 422);

        DB::transaction(function () use ($actor, $legacyId, $user) {
            User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $employee = LegacyRow::where('source_table', 'Employee')->where('source_id', (string) $legacyId)->lockForUpdate()->firstOrFail();
            if (DB::table('payroll_employee_links')->where('legacy_employee_id', $legacyId)->orWhere('user_id', $user->id)->exists()) {
                throw ValidationException::withMessages(['user_id' => 'این کارمند قبلاً پیوند داده شده است.']);
            }
            DB::table('payroll_employee_links')->insert(['legacy_employee_id' => $legacyId, 'user_id' => $user->id, 'linked_by' => $actor->id, 'created_at' => now(), 'updated_at' => now()]);
            $kinds = ['Data' => 'salary', 'Working' => 'attendance', 'WorkingTime' => 'summary', 'Loan' => 'loan', 'Pardakhti_Hoqoq' => 'payment', 'Tarakonesh' => 'transaction', 'BalanceEndYear' => 'balance'];
            foreach (LegacyRow::where('legacy_employee_id', $employee->legacy_employee_id)->whereIn('source_table', array_keys($kinds))->orderBy('id')->get() as $row) {
                $p = $row->payload;
                $kind = $kinds[$row->source_table];
                $year = (int) ($p['Year_sh'] ?? 0);
                $month = match ($kind) {
                    'salary' => (int) ($p['MonthD'] ?? 0),
                    'attendance', 'summary' => (int) ($p['Month_sh'] ?? -1) + 1,
                    'loan' => (int) ($p['Month_number'] ?? -1) + 1,
                    'payment' => (int) ($p['Month_P'] ?? -1) + 1,
                    default => 0,
                };
                $day = $kind === 'attendance' ? (int) ($p['DayRow'] ?? -1) + 1 : 0;
                if ($year < 1300 || $year > 1600 || $month < 0 || $month > 12 || $day < 0 || $day > 31) {
                    throw ValidationException::withMessages(['user_id' => 'دوره یکی از رکوردهای قدیمی معتبر نیست؛ پیوند انجام نشد.']);
                }
                $key = in_array($kind, ['salary', 'attendance', 'summary'], true)
                    ? "$kind:{$user->id}:$year:$month:$day"
                    : "legacy:{$row->source_table}:{$row->source_id}";
                if (PayrollEntry::where('record_key', $key)->exists()) {
                    throw ValidationException::withMessages(['user_id' => 'رکورد تکراری در دوره قدیمی وجود دارد؛ پیوند انجام نشد.']);
                }
                PayrollEntry::create(['record_key' => $key, 'user_id' => $user->id, 'year' => $year, 'month' => $month, 'day' => $day, 'kind' => $kind, 'payload' => $p, 'updated_by' => $actor->id]);
            }
            app(AuditService::class)->record('payroll.employee.linked', $user, null, ['legacy_id' => $legacyId]);
        });
    }
}
