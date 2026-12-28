<?php

namespace App\Modules\Payroll\Services;

use App\Core\Users\Contracts\UserServiceInterface;
use App\Core\Users\Models\UserProfile;
use App\Models\User;
use App\Modules\Payroll\Models\LegacyRow;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class LegacyPayrollUsers
{
    public function authorized(User $actor): bool
    {
        return $actor->hasPermission('users.create')
            && ($actor->isSystemAdmin() || app(PayrollAccess::class)->staff($actor));
    }

    private function nationalId(mixed $value): ?string
    {
        $digits = strtr(trim((string) $value), array_combine(
            preg_split('//u', '۰۱۲۳۴۵۶۷۸۹٠١٢٣٤٥٦٧٨٩', -1, PREG_SPLIT_NO_EMPTY),
            str_split('01234567890123456789')
        ));
        if (! preg_match('/^\d{10}$/D', $digits) || preg_match('/^(\d)\1{9}$/D', $digits)) {
            return null;
        }
        $sum = 0;
        for ($i = 0; $i < 9; $i++) {
            $sum += (int) $digits[$i] * (10 - $i);
        }
        $check = $sum % 11;

        return (int) $digits[9] === ($check < 2 ? $check : 11 - $check) ? $digits : null;
    }

    public function import(User $actor, int $legacyId): string
    {
        abort_unless($this->authorized($actor), 403);

        return DB::transaction(function () use ($actor, $legacyId) {
            $row = LegacyRow::where('source_table', 'Employee')->where('source_id', (string) $legacyId)
                ->lockForUpdate()->firstOrFail();
            if (DB::table('payroll_employee_links')->where('legacy_employee_id', $legacyId)->exists()) {
                return 'already_imported';
            }
            $data = $row->payload;
            $first = trim((string) ($data['Name'] ?? ''));
            $last = trim((string) ($data['Last Name'] ?? ''));
            if ($first === '' || $last === '' || mb_strlen($first) > 100 || mb_strlen($last) > 100) {
                throw ValidationException::withMessages(['employee' => 'نام کارمند قدیمی معتبر نیست.']);
            }
            $nationalId = $this->nationalId($data['Meli'] ?? null);
            $profile = $nationalId ? UserProfile::where('national_id', $nationalId)->lockForUpdate()->first() : null;
            if ($profile) {
                $user = User::whereKey($profile->user_id)->lockForUpdate()->firstOrFail();
                if ($user->isSystemAdmin() || DB::table('payroll_employee_links')->where('user_id', $user->id)->exists()) {
                    throw ValidationException::withMessages(['employee' => 'شناسه ملی به حساب دیگری اختصاص دارد.']);
                }
                $result = 'existing_user';
            } else {
                $username = 'kpmm_'.$legacyId;
                $email = $username.'@import.invalid';
                if (User::where('username', $username)->orWhere('email', $email)->exists()) {
                    throw ValidationException::withMessages(['employee' => 'نام کاربری پیشنهادی قبلاً استفاده شده است.']);
                }
                // New accounts remain inactive until an administrator sets real login details.
                $user = app(UserServiceInterface::class)->create([
                    'first_name' => $first, 'last_name' => $last, 'username' => $username,
                    'email' => $email, 'national_id' => $nationalId, 'status' => 'inactive',
                ]);
                $result = 'created';
            }
            app(LegacyPayrollLinker::class)->link($actor, $legacyId, $user);

            return $result;
        });
    }
}
