<?php

namespace App\Modules\Operations\Services;

use App\Core\Audit\Services\AuditService;
use App\Models\User;
use App\Modules\Operations\Models\Attendance;
use App\Modules\Operations\Models\EmployeeHistory;
use App\Modules\Operations\Models\EmployeeRecord;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class HrService
{
    public function view(User $u, EmployeeRecord $record): bool
    {
        return $u->isActive() && ($record->user_id === $u->id || app(OperationsAccess::class)->staff($u, 'hr'));
    }

    public function save(User $actor, User $employee, array $v): EmployeeRecord
    {
        abort_unless(app(OperationsAccess::class)->staff($actor, 'hr'), 403);

        return DB::transaction(function () use ($actor, $employee, $v) {
            User::whereKey($employee->id)->lockForUpdate()->firstOrFail();
            $record = EmployeeRecord::where('user_id', $employee->id)->lockForUpdate()->first();
            if ($record) {
                abort_if($record->revision !== (int) $v['revision'], 409, 'پرونده تغییر کرده است.');
            } else {
                $record = new EmployeeRecord(['user_id' => $employee->id]);
            }
            if (! empty($v['started_on']) && ! empty($v['contract_ends_on']) && $v['contract_ends_on'] < $v['started_on']) {
                throw ValidationException::withMessages(['contract_ends_on' => 'پایان قرارداد پیش از شروع همکاری است.']);
            }
            if (EmployeeRecord::where('personnel_code', $v['personnel_code'])->when($record->exists, fn ($q) => $q->where('id', '!=', $record->id))->exists()) {
                throw ValidationException::withMessages(['personnel_code' => 'کد پرسنلی تکراری است.']);
            }
            $private = array_intersect_key($v['private_data'] ?? [], array_flip(['national_id', 'birth_date', 'emergency_name', 'emergency_phone', 'address', 'notes']));
            $record->fill(['personnel_code' => $v['personnel_code'], 'employment_type' => $v['employment_type'], 'employment_status' => $v['employment_status'], 'started_on' => $v['started_on'] ?? null, 'contract_ends_on' => $v['contract_ends_on'] ?? null, 'private_data' => $private]);
            if ($record->exists) {
                $record->revision++;
            }
            $record->save();
            EmployeeHistory::create(['record_id' => $record->id, 'actor_id' => $actor->id, 'revision' => $record->revision, 'snapshot' => array_merge($record->only(['personnel_code', 'employment_type', 'employment_status', 'started_on', 'contract_ends_on']), ['private_data' => $record->private_data]), 'created_at' => now()]);
            app(AuditService::class)->record('hr.employee.updated', $record, null, ['revision' => $record->revision, 'changed_fields' => array_keys($v)]);

            return $record;
        });
    }

    public function punch(User $u, bool $out, string $key): Attendance
    {
        abort_unless($u->isActive(), 403);

        return DB::transaction(function () use ($u, $out, $key) {
            User::whereKey($u->id)->lockForUpdate()->firstOrFail();
            $receipt = DB::table('hr_attendance_receipts')->where('request_key', $key)->first();
            if ($receipt) {
                abort_unless((int) $receipt->actor_id === $u->id && $receipt->kind === ($out ? 'checkout' : 'checkin'), 409, 'شناسهٔ ثبت با اقدام دیگری استفاده شده است.');

                return Attendance::findOrFail($receipt->attendance_id);
            }
            $open = Attendance::where('user_id', $u->id)->whereNull('checked_out_at')->lockForUpdate()->first();
            if ($out) {
                if (! $open) {
                    throw ValidationException::withMessages(['attendance' => 'ورود بازی برای ثبت خروج وجود ندارد.']);
                }
                $open->update(['checked_out_at' => now('UTC'), 'revision' => $open->revision + 1]);
                $result = $open;
            } else {
                if ($open) {
                    throw ValidationException::withMessages(['attendance' => 'ابتدا خروج نوبت قبلی را ثبت کنید.']);
                }
                $result = Attendance::create(['user_id' => $u->id, 'actor_id' => $u->id, 'checked_in_at' => now('UTC'), 'source' => 'web', 'request_key' => $key]);
            }
            DB::table('hr_attendance_receipts')->insert(['request_key' => $key, 'attendance_id' => $result->id, 'actor_id' => $u->id, 'kind' => $out ? 'checkout' : 'checkin', 'created_at' => now()]);
            app(AuditService::class)->record($out ? 'hr.attendance.checkout' : 'hr.attendance.checkin', $result);

            return $result;
        });
    }

    public function correct(User $actor, User $employee, array $v, ?Attendance $attendance = null): Attendance
    {
        abort_unless(app(OperationsAccess::class)->staff($actor, 'hr'), 403);

        return DB::transaction(function () use ($actor, $employee, $v, $attendance) {
            User::whereKey($employee->id)->lockForUpdate()->firstOrFail();
            if (! $attendance) {
                $prior = Attendance::where('request_key', $v['request_key'])->first();
                if ($prior) {
                    abort_unless($prior->user_id === $employee->id, 409);

                    return $prior;
                }
            }
            $row = $attendance ? Attendance::whereKey($attendance->id)->lockForUpdate()->firstOrFail() : new Attendance(['user_id' => $employee->id, 'actor_id' => $actor->id, 'request_key' => $v['request_key']]);
            abort_if($row->user_id !== $employee->id, 404);
            if ($row->exists) {
                abort_if($row->revision !== (int) $v['revision'], 409);
            }
            $start = CarbonImmutable::createFromFormat('Y-m-d\TH:i:s', $v['checked_in_at'], 'Asia/Tehran')->utc();
            $end = empty($v['checked_out_at']) ? null : CarbonImmutable::createFromFormat('Y-m-d\TH:i:s', $v['checked_out_at'], 'Asia/Tehran')->utc();
            if ($start->isFuture() || ($end && ($end <= $start || $end->isFuture() || $start->diffInHours($end, true) > 48))) {
                throw ValidationException::withMessages(['checked_out_at' => 'بازهٔ حضور باید معتبر، گذشته و حداکثر ۴۸ ساعته باشد.']);
            }
            $overlap = Attendance::where('user_id', $employee->id)->when($row->exists, fn ($q) => $q->where('id', '!=', $row->id))->where(fn ($q) => $q->whereNull('checked_out_at')->orWhere('checked_out_at', '>', $start))->when($end, fn ($q) => $q->where('checked_in_at', '<', $end))->exists();
            if ($overlap) {
                throw ValidationException::withMessages(['checked_in_at' => 'بازه با حضور ثبت‌شدهٔ دیگری هم‌پوشانی دارد.']);
            }
            $before = $row->exists ? ['checked_in_at' => $row->checked_in_at?->toISOString(), 'checked_out_at' => $row->checked_out_at?->toISOString()] : null;
            $row->fill(['checked_in_at' => $start, 'checked_out_at' => $end, 'source' => 'corrected', 'correction_reason' => $v['reason']]);
            if ($row->exists) {
                $row->revision++;
            }
            $row->save();
            app(AuditService::class)->record('hr.attendance.corrected', $row, $before, ['checked_in_at' => $start->toISOString(), 'checked_out_at' => $end?->toISOString()], ['reason' => $v['reason']]);

            return $row;
        });
    }
}
