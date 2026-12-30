<?php

namespace App\Modules\Payroll\Services;

use App\Core\Audit\Services\AuditService;
use App\Models\User;
use App\Modules\Payroll\Models\PayrollEntry;
use App\Modules\Payroll\Models\Payslip;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class PayrollWriter
{
    public function save(User $actor, User $user, int $year, int $month, int $day, string $kind, array $payload, ?int $revision): PayrollEntry
    {
        abort_unless(app(PayrollAccess::class)->staff($actor), 403);
        abort_unless($user->isActive() && $user->departments()->where('departments.is_active', true)->exists(), 422);

        return DB::transaction(function () use ($actor, $user, $year, $month, $day, $kind, $payload, $revision) {
            User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            if (in_array($kind, ['salary', 'summary', 'attendance'], true) && Payslip::where('user_id', $user->id)->where('year', $year)->where('month', $month)->exists()) {
                throw ValidationException::withMessages(['period' => 'فیش این دوره منتشر شده و اطلاعات آن قابل تغییر نیست.']);
            }
            $key = "$kind:{$user->id}:$year:$month:$day";
            $entry = PayrollEntry::where('record_key', $key)->lockForUpdate()->first();
            if ($entry && $entry->revision !== $revision) {
                abort(409, 'اطلاعات توسط کاربر دیگری تغییر کرده است.');
            }
            if (! $entry && $revision !== null && $revision !== 0) {
                abort(409);
            }
            $entry ??= new PayrollEntry(['record_key' => $key, 'user_id' => $user->id, 'year' => $year, 'month' => $month, 'day' => $day, 'kind' => $kind, 'revision' => 0]);
            $entry->fill(['payload' => $payload, 'revision' => $entry->revision + 1, 'updated_by' => $actor->id])->save();
            app(AuditService::class)->record('payroll.entry.saved', $entry, null, ['kind' => $kind, 'year' => $year, 'month' => $month]);

            return $entry;
        });
    }

    public function publish(User $actor, User $user, int $year, int $month): Payslip
    {
        abort_unless(app(PayrollAccess::class)->staff($actor), 403);
        abort_unless($user->isActive() && $user->departments()->where('departments.is_active', true)->exists(), 422);

        $result = DB::transaction(function () use ($actor, $user, $year, $month) {
            User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            if (Payslip::where('user_id', $user->id)->where('year', $year)->where('month', $month)->exists()) {
                return ValidationException::withMessages(['period' => 'فیش این دوره قبلاً منتشر شده است.']);
            }
            try {
                $snapshot = app(PayrollCalculator::class)->preview($user->id, $year, $month);
            } catch (ValidationException $e) {
                return $e;
            }
            if ($snapshot['warnings'] || $snapshot['net'] < 0) {
                return ValidationException::withMessages(['period' => 'پیش از انتشار، هشدارهای محاسبه و خالص حقوق را بررسی کنید.']);
            }
            $snapshot['employee_name'] = $user->name;
            $snapshot['print_details'] = app(PayslipPrintDetails::class)->capture($user, $year, $month);
            $snapshot['insurance_print'] = app(PayslipPrintData::class)->insurance($user->id, $year, $month);
            $slip = Payslip::create(['user_id' => $user->id, 'year' => $year, 'month' => $month, 'snapshot' => $snapshot, 'published_by' => $actor->id]);
            app(AuditService::class)->record('payroll.payslip.published', $slip, null, ['year' => $year, 'month' => $month]);

            return $slip;
        });
        if ($result instanceof ValidationException) {
            throw $result;
        }

        return $result;
    }
}
