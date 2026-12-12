<?php

namespace App\Modules\Sales\Http\Controllers;

use App\Core\Audit\Services\AuditService;
use App\Core\Settings\Services\SystemSettingsService;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Sales\Models\TaxDispatch;
use App\Modules\Sales\Models\TaxProfile;
use App\Modules\Sales\Services\SalesAccess;
use App\Modules\Sales\Services\TaxCredentialValidator;
use App\Modules\Sales\Tax\TaxApiClient;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class TaxSettingsController extends Controller
{
    private function authorizeSettings(Request $r): void
    {
        abort_unless(app(SalesAccess::class)->admin($r->user()), 403);
        abort_unless(Schema::hasTable('sales_tax_profiles'), 503, 'به‌روزرسانی ساختار تنظیمات مالیاتی اجرا نشده است.');
    }

    public function show(Request $r)
    {
        $this->authorizeSettings($r);

        return Inertia::render('Sales/TaxSettings', ['profile' => TaxProfile::findOrFail(1)->publicConfiguration(), 'users' => User::operational()->where('status', 'active')->get(['id', 'name']), 'connectionCheck' => $r->session()->get('tax_connection_check'), 'secure' => $r->isSecure(), 'nextSerial' => Schema::hasTable('sales_tax_sequences') ? (string) (DB::table('sales_tax_sequences')->where('memory_id', TaxProfile::findOrFail(1)->memory_id)->value('next_serial') ?? '') : '']);
    }

    public function check(Request $r, TaxApiClient $client)
    {
        $this->authorizeSettings($r);
        try {
            $info = $client->fiscalInformation(TaxProfile::findOrFail(1));
        } catch (\Throwable) {
            throw ValidationException::withMessages(['connection' => 'پاسخ اتصال دریافت نشد؛ حافظهٔ مالیاتی، گواهی و دسترسی اینترنت سرور را بررسی کنید.']);
        }
        $expected = app(SystemSettingsService::class)->get(['organization.economic_code' => null])['organization.economic_code'];
        if ($expected && ($info['economicCode'] ?? null) !== $expected) {
            throw ValidationException::withMessages(['connection' => 'شمارهٔ اقتصادی حافظه با اطلاعات سازمان تطابق ندارد.']);
        }

        return back()->with('tax_connection_check', ['name' => mb_substr(is_string($info['nameTrade'] ?? null) ? $info['nameTrade'] : '', 0, 255), 'fiscal_status' => mb_substr(is_string($info['fiscalStatus'] ?? null) ? $info['fiscalStatus'] : 'نامشخص', 0, 100), 'checked_at' => now()->toIso8601String()])->with('success', 'پاسخ استعلام حافظهٔ مالیاتی دریافت شد؛ هیچ فاکتوری ارسال نشد.');
    }

    public function save(Request $r, TaxCredentialValidator $validator)
    {
        $this->authorizeSettings($r);
        $data = $r->validate(['next_serial' => 'nullable|integer|min:1|max:1099511627775', 'revision' => 'required|integer|min:1', 'memory_id' => ['required', 'regex:/^[A-Za-z0-9]{6}$/D'], 'signer_mode' => 'required|in:uploaded_key', 'sender_ids' => 'present|array|max:100', 'sender_ids.*' => 'integer|distinct|exists:users,id', 'inquirer_ids' => 'present|array|max:100', 'inquirer_ids.*' => 'integer|distinct|exists:users,id', 'certificate_file' => 'nullable|file|max:64', 'private_key_file' => 'nullable|file|max:64', 'tax_key_password' => 'nullable|string|max:500']);
        foreach (array_unique(array_merge($data['sender_ids'], $data['inquirer_ids'])) as $id) {
            if (! User::operational()->where('status', 'active')->whereKey($id)->exists()) {
                throw ValidationException::withMessages(['sender_ids' => 'کاربران مجاز باید فعال باشند.']);
            }
        }
        $certificate = null;
        $key = null;
        $metadata = null;
        if ($r->hasFile('certificate_file') || $r->hasFile('private_key_file')) {
            if (! $r->isSecure()) {
                throw ValidationException::withMessages(['certificate_file' => 'بارگذاری کلید امضا فقط از طریق اتصال HTTPS مجاز است.']);
            }
            if ($data['signer_mode'] !== 'uploaded_key' || ! $r->hasFile('certificate_file') || ! $r->hasFile('private_key_file')) {
                throw ValidationException::withMessages(['certificate_file' => 'برای جایگزینی امضا، گواهی و کلید خصوصی را با هم انتخاب کنید.']);
            }
            $certificate = $validator->normalizeCertificate($r->file('certificate_file')->getContent());
            $key = $r->file('private_key_file')->getContent();
            $metadata = $validator->inspect($certificate, $key, $data['tax_key_password'] ?? null);
        }
        DB::transaction(function () use ($data, $certificate, $key, $metadata) {
            $p = TaxProfile::lockForUpdate()->findOrFail(1);
            abort_if($p->revision !== (int) $data['revision'], 409, 'تنظیمات تغییر کرده است؛ صفحه را تازه‌سازی کنید.');
            $old = $p->publicConfiguration();
            $memory = strtoupper($data['memory_id']);
            if ($p->memory_id && $p->memory_id !== $memory && Schema::hasTable('sales_tax_dispatches') && TaxDispatch::where('memory_id', $p->memory_id)->whereIn('status', ['prepared', 'sending', 'pending', 'uncertain', 'not_found'])->exists()) {
                throw ValidationException::withMessages(['memory_id' => 'پیش از تغییر حافظه، نتیجهٔ درخواست‌های باز را تعیین کنید.']);
            }
            if (isset($data['next_serial'])) {
                abort_unless(Schema::hasTable('sales_tax_sequences'), 503);
                $seq = DB::table('sales_tax_sequences')->where('memory_id', $memory)->lockForUpdate()->first();
                if ($seq && (int) $data['next_serial'] < (int) $seq->next_serial) {
                    throw ValidationException::withMessages(['next_serial' => 'شمارندهٔ سریال مالیاتی نمی‌تواند کاهش پیدا کند.']);
                }
                if ($seq) {
                    DB::table('sales_tax_sequences')->where('memory_id', $memory)->update(['next_serial' => (int) $data['next_serial'], 'updated_at' => now()]);
                } else {
                    DB::table('sales_tax_sequences')->insert(['memory_id' => $memory, 'next_serial' => (int) $data['next_serial'], 'created_at' => now(), 'updated_at' => now()]);
                }
            }
            $sameMemory = $p->memory_id === strtoupper($data['memory_id']);
            $updates = ['memory_id' => strtoupper($data['memory_id']), 'signer_mode' => $data['signer_mode'], 'sender_ids' => array_map('intval', $data['sender_ids']), 'inquirer_ids' => array_map('intval', $data['inquirer_ids']), 'revision' => $p->revision + 1];
            if ($key !== null) {
                $updates += ['certificate_thumbprint' => $metadata['thumbprint'], 'certificate_metadata' => $metadata, 'certificate_pem' => $certificate, 'private_key' => $key, 'key_password' => $data['tax_key_password'] ?? null];
            } elseif ($p->signer_mode !== 'uploaded_key' || ! $p->getRawOriginal('private_key') || ! $sameMemory) {
                throw ValidationException::withMessages(['certificate_file' => 'گواهی و کلید خصوصی این حافظهٔ مالیاتی را بارگذاری کنید.']);
            }
            $p->update($updates);
            app(AuditService::class)->record('sales.tax.settings.updated', $p, $old, $p->publicConfiguration());
        });

        return back()->with('success', 'تنظیمات اتصال مالیاتی ذخیره شد؛ این کار به معنی ارسال فاکتور یا تأیید اتصال نیست.');
    }
}
