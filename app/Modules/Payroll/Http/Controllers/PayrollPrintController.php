<?php

namespace App\Modules\Payroll\Http\Controllers;

use App\Core\Audit\Services\AuditService;
use App\Core\Settings\Services\SystemSettingsService;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Payroll\Models\PayrollEntry;
use App\Modules\Payroll\Models\Payslip;
use App\Modules\Payroll\Services\PayrollAccess;
use App\Modules\Payroll\Services\PayrollSettlement;
use App\Modules\Payroll\Services\PayslipPrintData;
use App\Modules\Payroll\Services\PayslipPrintDetails;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use IntlCalendar;

final class PayrollPrintController extends Controller
{
    private function authorizeStaff(Request $request): void
    {
        $access = app(PayrollAccess::class);
        abort_unless($request->user()->isActive(), 403);
        abort_unless($access->ready(), 503, 'ساختار حقوق و دستمزد هنوز به‌روز نشده است.');
        abort_unless($access->staff($request->user()), 403);
    }

    private function period(Request $request): array
    {
        return $request->validate(['year' => 'required|integer|between:1300,1600', 'month' => 'required|integer|between:1,12']);
    }

    private function person(int $id): User
    {
        return User::operational()->findOrFail($id);
    }

    private function saveRecord(Request $request, User $user, string $kind, int $year, int $month, array $payload, int $revision): PayrollEntry
    {
        return DB::transaction(function () use ($request, $user, $kind, $year, $month, $payload, $revision) {
            User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $key = "$kind:{$user->id}:$year:$month:0";
            $entry = PayrollEntry::where('record_key', $key)->lockForUpdate()->first();
            abort_if(($entry?->revision ?? 0) !== $revision, 409, 'اطلاعات تغییر کرده است؛ صفحه را تازه‌سازی کنید.');
            $entry ??= new PayrollEntry(['record_key' => $key, 'user_id' => $user->id, 'kind' => $kind,
                'year' => $year, 'month' => $month, 'day' => 0, 'revision' => 0]);
            $entry->fill(['payload' => $payload, 'revision' => $revision + 1, 'updated_by' => $request->user()->id])->save();
            app(AuditService::class)->record('payroll.print_record.saved', $entry, null, ['kind' => $kind, 'year' => $year, 'month' => $month]);

            return $entry;
        });
    }

    public function center(Request $request)
    {
        $this->authorizeStaff($request);
        $calendar = IntlCalendar::createInstance('Asia/Tehran', 'fa_IR@calendar=persian');
        $request->mergeIfMissing(['year' => $calendar->get(IntlCalendar::FIELD_YEAR),
            'month' => $calendar->get(IntlCalendar::FIELD_MONTH) + 1]);
        $period = $this->period($request);
        $year = (int) $period['year'];
        $month = (int) $period['month'];
        $slips = Payslip::where('year', $year)->where('month', $month)->get()->keyBy('user_id');
        $settlements = PayrollEntry::where('kind', 'settlement')->where('year', $year)->where('month', $month)->pluck('revision', 'user_id');
        $salaryIds = PayrollEntry::where('kind', 'salary')->where('year', $year)->whereBetween('month', [1, $month])->select('user_id');
        $people = User::operational()->where(function ($q) use ($salaryIds, $slips, $settlements) {
            $q->whereIn('id', $salaryIds)->orWhereIn('id', $slips->keys())->orWhereIn('id', $settlements->keys());
        })->orderBy('name')->get(['id', 'name'])->map(fn ($u) => [
            'id' => $u->id, 'name' => $u->name, 'slip_id' => $slips->get($u->id)?->id,
            'insurance' => $slips->has($u->id) && (bool) ($slips->get($u->id)->snapshot['insurance_print']
                ?? app(PayslipPrintData::class)->insurance($u->id, $year, $month)),
            'settlement' => $settlements->has($u->id),
        ]);

        return Inertia::render('Payroll/PrintCenter', compact('year', 'month', 'people'))
            ->toResponse($request)->header('Cache-Control', 'private, no-store');
    }

    public function employee(Request $request, int $user)
    {
        $this->authorizeStaff($request);
        $period = $this->period($request);
        $person = $this->person($user);
        $profile = PayrollEntry::where('record_key', "print_profile:$user:0:0:0")->first();
        $slip = Payslip::where('user_id', $user)->where($period)->first();
        $settlement = PayrollEntry::where('record_key', "settlement:$user:{$period['year']}:{$period['month']}:0")->first();

        return response()->json(['identity' => app(PayslipPrintDetails::class)->identity($person),
            'profile_revision' => $profile?->revision ?? 0,
            'allocation' => $slip ? app(PayslipPrintData::class)->allocation($slip) : null,
            'net' => $slip?->snapshot['net'] ?? null,
            'defaults' => app(PayrollSettlement::class)->defaults($user, (int) $period['year'], (int) $period['month']),
            'settlement' => $settlement?->payload, 'settlement_revision' => $settlement?->revision ?? 0])
            ->header('Cache-Control', 'private, no-store');
    }

    public function profile(Request $request, int $user)
    {
        $this->authorizeStaff($request);
        $v = $request->validate(['revision' => 'required|integer|min:0', 'education' => 'nullable|string|max:100',
            'gender' => 'nullable|in:خانم,آقا', 'bank_account' => 'nullable|string|max:40', 'iban' => 'nullable|string|max:34']);
        $this->saveRecord($request, $this->person($user), 'print_profile', 0, 0,
            array_intersect_key($v, array_flip(['education', 'gender', 'bank_account', 'iban'])), (int) $v['revision']);

        return response()->json(['saved' => true]);
    }

    public function allocation(Request $request, Payslip $slip)
    {
        $this->authorizeStaff($request);
        $v = $request->validate(['company' => 'required|integer|min:0', 'revision' => 'required|integer|min:0']);
        $net = (int) ($slip->snapshot['net'] ?? 0);
        abort_if($v['company'] > $net, 422, 'مبلغ حساب شرکت از خالص حقوق بیشتر است.');
        $this->saveRecord($request, $this->person($slip->user_id), 'allocation', $slip->year, $slip->month,
            ['company' => (int) $v['company']], (int) $v['revision']);

        return response()->json(['saved' => true]);
    }

    private function settlementValues(Request $request): array
    {
        return $request->validate(['year' => 'required|integer|between:1300,1600', 'month' => 'required|integer|between:1,12',
            'daily' => 'required|integer|min:1|max:1000000000000', 'bonus_daily' => 'required|integer|min:1|max:1000000000000',
            'minimum_daily' => 'required|integer|min:1|max:1000000000000', 'worked_days' => 'required|numeric|min:0|max:366',
            'service_days' => 'required|numeric|min:0|max:36525', 'leave_days' => 'required|numeric|min:0|max:3650',
            'paid_bonus' => 'required|integer|min:0|max:1000000000000000', 'paid_severance' => 'required|integer|min:0|max:1000000000000000',
            'paid_leave' => 'required|integer|min:0|max:1000000000000000']);
    }

    public function preview(Request $request, int $user)
    {
        $this->authorizeStaff($request);
        $this->person($user);
        $v = $this->settlementValues($request);
        $service = app(PayrollSettlement::class);
        $days = $service->defaults($user, (int) $v['year'], (int) $v['month'])['year_days'];
        abort_if($v['worked_days'] > $days, 422);

        return response()->json($service->calculate($v, $days))->header('Cache-Control', 'private, no-store');
    }

    public function settlement(Request $request, int $user)
    {
        $this->authorizeStaff($request);
        $person = $this->person($user);
        $v = $this->settlementValues($request);
        $control = $request->validate(['revision' => 'required|integer|min:0', 'reviewed' => 'accepted']);
        $service = app(PayrollSettlement::class);
        $days = $service->defaults($user, (int) $v['year'], (int) $v['month'])['year_days'];
        abort_if($v['worked_days'] > $days, 422);
        $result = $service->calculate($v, $days);
        abort_if($result['overpaid'], 422, 'مبالغ پرداخت‌شده از محاسبه بیشتر است؛ ابتدا بررسی کنید.');
        $payload = ['inputs' => $v, 'result' => $result, 'employee_name' => $person->name,
            'identity' => app(PayslipPrintDetails::class)->identity($person)];
        $this->saveRecord($request, $person, 'settlement', (int) $v['year'], (int) $v['month'], $payload, (int) $control['revision']);

        return response()->json(['saved' => true]);
    }

    public function batch(Request $request)
    {
        $this->authorizeStaff($request);
        $v = $request->validate(['year' => 'required|integer|between:1300,1600', 'month' => 'required|integer|between:1,12',
            'variant' => 'required|in:normal,insurance,settlement', 'paper' => 'required|in:a4,a5,bulk',
            'users' => 'required|array|min:1|max:300', 'users.*' => 'required|integer|distinct']);
        $branding = app(SystemSettingsService::class)->get(['organization.name' => null, 'organization.logo.path' => null]);
        $ids = array_map('intval', $v['users']);
        abort_unless(User::operational()->whereIn('id', $ids)->count() === count($ids), 404);
        $sheets = [];
        foreach ($ids as $id) {
            if ($v['variant'] === 'settlement') {
                $entry = PayrollEntry::where('record_key', "settlement:$id:{$v['year']}:{$v['month']}:0")->firstOrFail();
                $sheets[] = ['year' => (int) $v['year'], 'month' => (int) $v['month'], 'settlement' => $entry->payload];
            } else {
                $slip = Payslip::where('user_id', $id)->where('year', $v['year'])->where('month', $v['month'])->firstOrFail();
                $data = app(PayslipPrintData::class)->slip($slip);
                abort_if($v['variant'] === 'insurance' && ! $data['insurance_print'], 422, 'اطلاعات بیمه این فیش موجود نیست.');
                $sheets[] = ['year' => $slip->year, 'month' => $slip->month, 'snapshot' => $data];
            }
        }

        return Inertia::render('Payroll/PrintBatch', ['sheets' => $sheets, 'variant' => $v['variant'], 'paper' => $v['paper'],
            'organization' => $branding['organization.name'], 'logoUrl' => $branding['organization.logo.path'] ? route('payroll.print.logo', [], false) : null])
            ->toResponse($request)->header('Cache-Control', 'private, no-store');
    }

    public function logo(Request $request): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        $this->authorizeStaff($request);
        $path = app(SystemSettingsService::class)->get(['organization.logo.path' => null])['organization.logo.path'];
        abort_unless(filled($path) && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path, null, ['Content-Disposition' => 'inline',
            'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }
}
