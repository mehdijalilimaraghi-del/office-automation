<?php

declare(strict_types=1);

namespace App\Modules\Email\Http\Controllers;

use App\Core\Departments\Models\Department;
use App\Modules\Email\Contracts\EmailSender;
use App\Modules\Email\Contracts\MailboxGateway;
use App\Modules\Email\Models\EmailAccount;
use App\Modules\Email\Services\EmailAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

final class EmailAccountController
{
    public function index(Request $request, EmailAccess $access)
    {
        abort_unless($access->enter($request->user()), 403);
        $admin = $access->administer($request->user());
        $units = $request->user()->managedDepartments()->where('is_active', true)->get()->map(fn ($unit) => [
            'id' => $unit->id, 'name' => $unit->name,
            'members' => $unit->members()->operational()->where('status', 'active')->get(['users.id', 'users.name'])->map(fn ($user) => $user->only(['id', 'name'])),
            'delegate_ids' => DB::table('unit_email_delegates')->where('department_id', $unit->id)->pluck('user_id')->map(fn ($id) => (int) $id),
        ]);

        return Inertia::render('Email/Settings', ['canAdminister' => $admin, 'accounts' => $admin ? EmailAccount::with('department:id,name')->orderBy('id')->get()->map(fn ($account) => [...$account->toArray(), 'has_imap_password' => (bool) $account->imap_password, 'has_smtp_password' => (bool) $account->smtp_password]) : [], 'departments' => $admin ? Department::where('is_active', true)->orderBy('name')->get(['id', 'name']) : [], 'units' => $units]);
    }

    private function validated(Request $request, ?EmailAccount $account = null): array
    {
        $data = $request->validate([
            'department_id' => ['required', 'integer', Rule::exists('departments', 'id')->where('is_active', true)],
            'name' => ['required', 'string', 'max:150', 'not_regex:/[\r\n]/'], 'address' => ['required', 'email:rfc', 'max:254', Rule::unique('unit_email_accounts', 'address')->ignore($account?->id)],
            'imap_host' => ['required', 'string', 'max:253', 'regex:/\A[A-Za-z0-9.:-]+\z/'], 'imap_port' => ['required', 'integer', 'min:1', 'max:65535'],
            'imap_encryption' => ['required', Rule::in(['ssl', 'tls'])], 'imap_username' => ['required', 'string', 'max:254', 'not_regex:/[\r\n]/'],
            'imap_password' => [$account ? 'nullable' : 'required', 'string', 'max:2048'],
            'smtp_host' => ['required', 'string', 'max:253', 'regex:/\A[A-Za-z0-9.:-]+\z/'], 'smtp_port' => ['required', 'integer', 'min:1', 'max:65535'],
            'smtp_encryption' => ['required', Rule::in(['ssl', 'tls'])], 'smtp_username' => ['nullable', 'string', 'max:254', 'not_regex:/[\r\n]/'],
            'smtp_password' => ['nullable', 'string', 'max:2048'], 'use_imap_credentials' => ['required', 'boolean'],
            'sent_folder' => ['required', 'string', 'max:255', 'not_regex:/[\x00-\x1F]/'], 'trash_folder' => ['required', 'string', 'max:255', 'not_regex:/[\x00-\x1F]/'],
            'signature' => ['nullable', 'string', 'max:3000'], 'is_active' => ['required', 'boolean'],
        ]);
        if ($data['sent_folder'] === $data['trash_folder'] || strtoupper($data['trash_folder']) === 'INBOX') {
            throw ValidationException::withMessages(['trash_folder' => 'پوشهٔ حذف‌شده‌ها باید از صندوق ورودی و ارسالی متفاوت باشد.']);
        }
        if ($account && $account->getAttribute('address') !== $data['address'] && DB::table('unit_email_drafts')->where('account_id', $account->id)->exists()) {
            throw ValidationException::withMessages(['address' => 'این حساب سابقه دارد؛ برای نشانی متفاوت حساب تازه ایجاد و حساب قبلی را غیرفعال کنید.']);
        }
        if ($account && (int) $data['department_id'] !== (int) $account->department_id) {
            throw ValidationException::withMessages(['department_id' => 'واحد حساب موجود تغییر نمی‌کند؛ برای واحد دیگر حساب جدا بسازید.']);
        }
        if (empty($data['imap_password'])) {
            unset($data['imap_password']);
        }
        if ($data['use_imap_credentials']) {
            $data['smtp_username'] = null;
            $data['smtp_password'] = null;
        } elseif (empty($data['smtp_password'])) {
            unset($data['smtp_password']);
        }
        unset($data['use_imap_credentials']);

        return $data;
    }

    public function store(Request $request, EmailAccess $access)
    {
        abort_unless($access->administer($request->user()), 403);
        EmailAccount::create($this->validated($request));

        return back()->with('success', 'حساب ایمیل واحد ذخیره شد؛ اکنون ارتباط را آزمایش کنید.');
    }

    public function update(Request $request, EmailAccount $account, EmailAccess $access)
    {
        abort_unless($access->administer($request->user()), 403);
        $account->update($this->validated($request, $account));

        return back()->with('success', 'تنظیمات حساب ایمیل ذخیره شد.');
    }

    public function test(Request $request, EmailAccount $account, EmailAccess $access, MailboxGateway $gateway, EmailSender $sender)
    {
        abort_unless($access->administer($request->user()), 403);
        try {
            $folders = $gateway->folders($account);
            $sender->test($account);
        } catch (\Throwable) {
            return response()->json(['message' => 'آزمون اتصال ناموفق بود؛ میزبان، درگاه، اعتبار گواهی و اطلاعات ورود را بررسی کنید. هیچ ایمیلی ارسال نشد.'], 422);
        }

        return response()->json(['message' => 'ورود به IMAP و SMTP موفق بود؛ هیچ ایمیلی ارسال نشد.', 'folders' => $folders]);
    }

    public function delegates(Request $request, Department $department, EmailAccess $access)
    {
        abort_unless($access->manageUnit($request->user(), $department), 403);
        $data = $request->validate(['user_ids' => ['present', 'array', 'max:20'], 'user_ids.*' => ['integer', 'distinct']]);
        $ids = array_map('intval', $data['user_ids']);
        if ($department->members()->operational()->where('status', 'active')->whereIn('users.id', $ids)->count() !== count($ids)) {
            throw ValidationException::withMessages(['user_ids' => 'فقط اعضای فعال همین واحد را انتخاب کنید.']);
        }
        DB::transaction(function () use ($department, $ids): void {
            Department::whereKey($department->id)->lockForUpdate()->firstOrFail();
            DB::table('unit_email_delegates')->where('department_id', $department->id)->delete();
            foreach ($ids as $id) {
                DB::table('unit_email_delegates')->insert(['department_id' => $department->id, 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
            }
        });

        return back()->with('success', 'مسئولان ایمیل واحد ذخیره شدند. دسترسی خواندن، ارسال و حذف صندوق به همین افراد داده شد.');
    }
}
