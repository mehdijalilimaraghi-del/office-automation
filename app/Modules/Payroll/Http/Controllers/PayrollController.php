<?php

namespace App\Modules\Payroll\Http\Controllers;

use App\Core\Audit\Services\AuditService;
use App\Core\Departments\Models\Department;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Payroll\Models\LegacyRow;
use App\Modules\Payroll\Models\PayrollEntry;
use App\Modules\Payroll\Models\Payslip;
use App\Modules\Payroll\Services\AttendanceWorkbook;
use App\Modules\Payroll\Services\IranHolidaySource;
use App\Modules\Payroll\Services\LegacyPayrollUsers;
use App\Modules\Payroll\Services\MonthlyAttendance;
use App\Modules\Payroll\Services\PayrollAccess;
use App\Modules\Payroll\Services\PayrollCalculator;
use App\Modules\Payroll\Services\PayrollCalendar;
use App\Modules\Payroll\Services\PayrollWriter;
use App\Modules\Payroll\Services\PayrollWorkSchedule;
use DateTimeImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use IntlCalendar;
use RuntimeException;

final class PayrollController extends Controller
{
    private function guard(Request $r, bool $staff = false): PayrollAccess
    {
        $access = app(PayrollAccess::class);
        abort_unless($r->user()->isActive(), 403);
        abort_unless($access->ready(), 503, 'ساختار حقوق و دستمزد هنوز به‌روز نشده است.');
        if ($staff) {
            abort_unless($access->staff($r->user()), 403);
        }

        return $access;
    }

    private function people()
    {
        return User::operational()->where('status', 'active')->whereHas('departments', fn ($q) => $q->where('departments.is_active', true));
    }

    private function period(Request $r): array
    {
        $v = $r->validate(['year' => 'nullable|integer|between:1300,1600', 'month' => 'nullable|integer|between:1,12']);
        $cal = IntlCalendar::createInstance('Asia/Tehran', 'fa_IR@calendar=persian');

        return [(int) ($v['year'] ?? $cal->get(IntlCalendar::FIELD_YEAR)), (int) ($v['month'] ?? ($cal->get(IntlCalendar::FIELD_MONTH) + 1))];
    }

    public function index(Request $r, PayrollCalculator $calculator, PayrollCalendar $calendar)
    {
        $access = $this->guard($r);
        if (! $access->staff($r->user())) {
            return redirect()->route('payroll.mine');
        }
        [$year, $month] = $this->period($r);
        $v = $r->validate(['mode' => 'nullable|in:attendance,salary,slips,transactions', 'user_id' => 'nullable|integer']);
        $mode = $v['mode'] ?? 'attendance';
        $eligible = $this->people()->orderBy('name')->get(['id', 'name']);
        $roster = $mode === 'attendance' ? app(MonthlyAttendance::class) : null;
        $people = $roster ? $roster->peopleForMonth($year, $month) : $eligible;
        $id = (int) ($v['user_id'] ?? 0);
        $selected = $people->firstWhere('id', $id) ?? $eligible->firstWhere('id', $id);
        abort_if($id && ! $selected, 404);
        $entries = $id ? PayrollEntry::where('user_id', $id)->where('year', $year)
            ->where(function ($q) use ($month) {
                $q->where('month', $month)->orWhere('month', 0);
            })
            ->orderBy('day')->get() : collect();
        $slip = $id ? Payslip::where('user_id', $id)->where('year', $year)->where('month', $month)->first() : null;
        $preview = $slip?->snapshot;
        if (! $slip && $id && $entries->contains('kind', 'salary')) {
            try {
                $preview = $calculator->preview($id, $year, $month);
            } catch (ValidationException) {
                // A missing salary type is shown as an unconfigured period.
            }
        }

        $holidays = DB::table('payroll_holidays')->where('year', $year)->where('month', $month)->where('is_active', true)->pluck('day')->map(fn ($d) => (int) $d)->all();
        $settings = $access->settings();

        return Inertia::render('Payroll/Workspace', [
            'annualSalaries' => $id && $mode === 'salary' ? PayrollEntry::where('user_id', $id)->where('year', $year)->where('kind', 'salary')->where('day', 0)->get(['month', 'revision', 'payload'])->map(fn ($e) => ['month' => $e->month, 'revision' => $e->revision, 'payload' => $e->payload]) : [],
            'publishedMonths' => $id && $mode === 'salary' ? Payslip::where('user_id', $id)->where('year', $year)->pluck('month')->map(fn ($m) => (int) $m) : [],
            'mode' => $mode, 'people' => $people, 'userId' => $id ?: null, 'year' => $year, 'month' => $month,
            'selectedPerson' => $selected, 'availablePeople' => $roster ? $eligible->whereNotIn('id', $people->pluck('id'))->values() : [],
            'attendanceReadOnly' => $roster && $id && ! $eligible->contains('id', $id),
            'shift' => ['start' => $settings->shift_start === null ? null : (int) $settings->shift_start,
                'end' => $settings->shift_end === null ? null : (int) $settings->shift_end,
                'lunch' => $settings->lunch_minutes === null ? null : (int) $settings->lunch_minutes],
            'workweek' => (int) $settings->workweek_days,
            'thursdayShift' => ['start' => $settings->thursday_start === null ? null : (int) $settings->thursday_start,
                'end' => $settings->thursday_end === null ? null : (int) $settings->thursday_end,
                'lunch' => $settings->thursday_lunch === null ? null : (int) $settings->thursday_lunch],
            'days' => array_map(fn ($d) => $d + ['holiday' => in_array($d['day'], $holidays, true)], $calendar->days($year, $month)), 'entries' => $entries->map(fn ($e) => [
                'id' => $e->id, 'kind' => $e->kind, 'day' => $e->day, 'month' => $e->month, 'revision' => $e->revision, 'payload' => $e->payload,
            ]), 'preview' => $preview, 'slipId' => $slip?->id,
        ]);
    }

    public function printAttendance(Request $r, MonthlyAttendance $roster, PayrollCalendar $calendar)
    {
        $this->guard($r, true);
        $v = $r->validate(['year' => 'required|integer|between:1300,1600', 'month' => 'required|integer|between:1,12']);
        $year = (int) $v['year'];
        $month = (int) $v['month'];
        $people = $roster->peopleForMonth($year, $month);
        $holidays = DB::table('payroll_holidays')->where('year', $year)->where('month', $month)
            ->where('is_active', true)->pluck('day')->map(fn ($day) => (int) $day)->all();
        $days = array_map(fn ($day) => $day + ['holiday' => in_array($day['day'], $holidays, true)], $calendar->days($year, $month));

        return Inertia::render('Payroll/AttendancePrint', compact('year', 'month', 'people', 'days'))
            ->toResponse($r)->header('Cache-Control', 'private, no-store');
    }

    public function mine(Request $r)
    {
        $this->guard($r);

        return Inertia::render('Payroll/Mine', ['slips' => Payslip::where('user_id', $r->user()->id)
            ->orderByDesc('year')->orderByDesc('month')->get(['id', 'year', 'month', 'created_at'])]);
    }

    public function slip(Request $r, Payslip $slip)
    {
        $access = $this->guard($r);
        abort_unless($slip->user_id == $r->user()->id || $access->staff($r->user()), 404);

        $snapshot = app(\App\Modules\Payroll\Services\PayslipPrintData::class)->slip($slip);
        $branding = app(\App\Core\Settings\Services\SystemSettingsService::class)
            ->get(['organization.name' => null, 'organization.logo.path' => null]);
        $organization = $branding['organization.name'] ?: ($snapshot['print_details']['organization'] ?? null);

        return Inertia::render('Payroll/Slip', ['canManage' => $access->staff($r->user()), 'slip' => ['year' => $slip->year, 'month' => $slip->month,
            'snapshot' => $snapshot, 'organization' => $organization,
            'logo_url' => $branding['organization.logo.path'] ? route('payroll.slip.logo', $slip, false) : null,
            'published_at' => $slip->created_at]])
            ->toResponse($r)->header('Cache-Control', 'private, no-store');
    }

    public function slipLogo(Request $r, Payslip $slip): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        $access = $this->guard($r);
        abort_unless($slip->user_id == $r->user()->id || $access->staff($r->user()), 404);
        $path = app(\App\Core\Settings\Services\SystemSettingsService::class)
            ->get(['organization.logo.path' => null])['organization.logo.path'];
        abort_unless(filled($path) && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path, null, [
            'Content-Disposition' => 'inline',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function settings(Request $r)
    {
        $access = $this->guard($r);
        abort_unless($access->configure($r->user()) || $access->manager($r->user()) || $access->staff($r->user()), 403);
        $s = $access->settings();
        $configure = $access->configure($r->user());

        return Inertia::render('Payroll/Settings', [
            'settings' => ['department_id' => $s->department_id, 'delegates' => json_decode($s->delegates, true) ?? [], 'revision' => $s->revision,
                'shift_start' => $s->shift_start, 'shift_end' => $s->shift_end, 'lunch_minutes' => $s->lunch_minutes,
                'workweek_days' => (int) $s->workweek_days, 'thursday_start' => $s->thursday_start,
                'thursday_end' => $s->thursday_end, 'thursday_lunch' => $s->thursday_lunch],
            'departments' => $configure ? Department::where('is_active', true)->with('manager:id,name')->orderBy('name')->get(['id', 'name', 'manager_id']) : [],
            'people' => $this->people()->when(! $configure, fn ($q) => $q->whereHas('departments', fn ($d) => $d->where('departments.id', $s->department_id)))->with('departments:id,name')->orderBy('name')->get(['id', 'name']),
            'canConfigure' => $configure, 'canEditSettings' => $configure || $access->manager($r->user()), 'canManageRules' => $access->staff($r->user()),
            'holidayEndpoints' => $access->staff($r->user()) ? [
                'preview' => route('payroll.holidays.preview', [], false), 'import' => route('payroll.holidays.import', [], false),
            ] : null,
            'brackets' => $access->staff($r->user()) ? DB::table('payroll_tax_brackets')->orderByDesc('year')->orderBy('level')->get() : [],
            'holidays' => $access->staff($r->user()) ? DB::table('payroll_holidays')->orderByDesc('year')->orderBy('month')->orderBy('day')->get()
                ->map(fn ($h) => ['year' => (int) $h->year, 'month' => (int) $h->month, 'day' => (int) $h->day,
                    'is_active' => (bool) $h->is_active, 'occasion' => $h->occasion ?? null]) : [],
        ]);
    }

    public function saveSettings(Request $r)
    {
        $a = $this->guard($r);
        abort_unless($a->configure($r->user()) || $a->manager($r->user()), 403);
        $v = $r->validate(['revision' => 'required|integer|min:1', 'department_id' => 'nullable|integer|exists:departments,id',
            'delegates' => 'present|array|max:100', 'delegates.*' => 'integer|distinct|exists:users,id',
            'shift_start' => 'nullable|integer|between:0,1439', 'shift_end' => 'nullable|integer|between:1,1440', 'lunch_minutes' => 'nullable|integer|between:0,720',
            'workweek_days' => 'sometimes|required|integer|in:5,6', 'thursday_start' => 'nullable|integer|between:0,1439',
            'thursday_end' => 'nullable|integer|between:1,1440', 'thursday_lunch' => 'nullable|integer|between:0,720']);
        DB::transaction(function () use ($r, $v, $a) {
            $s = DB::table('payroll_settings')->where('id', 1)->lockForUpdate()->firstOrFail();
            abort_if((int) $s->revision !== (int) $v['revision'], 409);
            $unit = $a->configure($r->user()) ? ($v['department_id'] ?? null) : $s->department_id;
            if ($unit && ! Department::whereKey($unit)->where('is_active', true)->whereHas('manager', fn ($q) => $q->where('status', 'active'))->exists()) {
                throw ValidationException::withMessages(['department_id' => 'واحد مسئول باید مدیر فعال داشته باشد.']);
            }
            $ids = array_values(array_unique(array_map('intval', $v['delegates'])));
            if (($unit ? $this->people()->whereIn('id', $ids)->whereHas('departments', fn ($q) => $q->where('departments.id', $unit))->count() : 0) !== count($ids)) {
                throw ValidationException::withMessages(['delegates' => 'مسئولان باید عضو فعال واحد انتخاب‌شده باشند.']);
            }
            $start = $v['shift_start'] ?? null;
            $end = $v['shift_end'] ?? null;
            $lunch = $v['lunch_minutes'] ?? null;
            if (($start !== null || $end !== null || $lunch !== null) && ($start === null || $end === null || $lunch === null || $end <= $start || $lunch >= $end - $start)) {
                throw ValidationException::withMessages(['shift_start' => 'بازه شیفت و مدت ناهار را کامل و معتبر وارد کنید.']);
            }
            $week = (int) ($v['workweek_days'] ?? $s->workweek_days);
            $thuStart = array_key_exists('thursday_start', $v) ? $v['thursday_start'] : $s->thursday_start;
            $thuEnd = array_key_exists('thursday_end', $v) ? $v['thursday_end'] : $s->thursday_end;
            $thuLunch = array_key_exists('thursday_lunch', $v) ? $v['thursday_lunch'] : $s->thursday_lunch;
            if ($week === 6 && ($start !== null || $thuStart !== null || $thuEnd !== null || $thuLunch !== null)
                && ! app(PayrollWorkSchedule::class)->valid(['start' => $thuStart, 'end' => $thuEnd, 'lunch' => $thuLunch])) {
                throw ValidationException::withMessages(['thursday_start' => 'ساعت شروع، پایان و ناهار پنجشنبه را کامل و معتبر وارد کنید.']);
            }
            DB::table('payroll_settings')->where('id', 1)->update(['department_id' => $unit, 'delegates' => json_encode($ids),
                'shift_start' => $start, 'shift_end' => $end, 'lunch_minutes' => $lunch, 'workweek_days' => $week,
                'thursday_start' => $thuStart, 'thursday_end' => $thuEnd, 'thursday_lunch' => $thuLunch,
                'revision' => $s->revision + 1, 'updated_at' => now()]);
            app(AuditService::class)->record('payroll.settings.updated', $r->user(), null, ['department_id' => $unit, 'delegates' => $ids]);
        });

        return back()->with('success', 'تنظیمات حقوق ذخیره شد.');
    }

    public function taxBracket(Request $r)
    {
        $this->guard($r, true);
        $v = $r->validate(['year' => 'required|integer|between:1300,1600', 'level' => 'required|integer|between:1,100',
            'lower_amount' => 'required|integer|min:0|max:1000000000000', 'upper_amount' => 'nullable|integer|gt:lower_amount|max:1000000000000',
            'percent' => 'required|integer|between:0,100', 'previous_tax' => 'required|integer|min:0|max:1000000000000']);
        DB::transaction(function () use ($v) {
            $overlap = DB::table('payroll_tax_brackets')->where('year', $v['year'])->where('level', '!=', $v['level'])
                ->when(isset($v['upper_amount']), fn ($q) => $q->where('lower_amount', '<', $v['upper_amount']))
                ->where(fn ($q) => $q->whereNull('upper_amount')->orWhere('upper_amount', '>', $v['lower_amount']))->exists();
            if ($overlap) {
                throw ValidationException::withMessages(['lower_amount' => 'بازه پله‌های مالیاتی هم‌پوشانی دارد.']);
            }
            DB::table('payroll_tax_brackets')->updateOrInsert(['year' => $v['year'], 'level' => $v['level']],
                array_merge($v, ['updated_at' => now(), 'created_at' => now()]));
        });

        return back()->with('success', 'پله مالیاتی ذخیره شد.');
    }

    public function links(Request $r)
    {
        $this->guard($r);
        abort_unless(app(LegacyPayrollUsers::class)->authorized($r->user()), 403);
        $linked = DB::table('payroll_employee_links')->pluck('legacy_employee_id')->map(fn ($id) => (int) $id);
        $ids = LegacyRow::where('source_table', 'Employee')->orderBy('id')->pluck('legacy_employee_id')->map(fn ($id) => (int) $id);

        return Inertia::render('Payroll/Links', [
            'pending' => $ids->diff($linked)->values(), 'imported' => $ids->intersect($linked)->count(),
        ]);
    }

    public function holiday(Request $r, PayrollCalendar $calendar)
    {
        $this->guard($r, true);
        $v = $r->validate(['year' => 'required|integer|between:1300,1600', 'month' => 'required|integer|between:1,12',
            'day' => 'required|integer|between:1,31', 'is_active' => 'required|boolean', 'occasion' => 'sometimes|nullable|string|max:1000']);
        if ($v['day'] > count($calendar->days($v['year'], $v['month']))) {
            throw ValidationException::withMessages(['day' => 'تاریخ تعطیلی معتبر نیست.']);
        }
        if (array_key_exists('occasion', $v) && ! $this->holidayOccasionReady()) {
            throw ValidationException::withMessages(['occasion' => self::HOLIDAY_SCHEMA_MESSAGE]);
        }
        $values = ['is_active' => $v['is_active'], 'updated_at' => now()];
        if (array_key_exists('occasion', $v)) {
            $occasion = trim($v['occasion'] ?? '');
            $values['occasion'] = $occasion === '' ? null : $occasion;
        }
        DB::table('payroll_holidays')->updateOrInsert(['year' => $v['year'], 'month' => $v['month'], 'day' => $v['day']], $values);
        app(AuditService::class)->record('payroll.holiday.updated', $r->user(), null, $v);

        return back()->with('success', 'تعطیلی دوره ذخیره شد.');
    }

    public function previewHolidays(Request $r, IranHolidaySource $source)
    {
        $this->guard($r, true);
        if (! $this->holidayOccasionReady()) {
            return response()->json(['message' => self::HOLIDAY_SCHEMA_MESSAGE], 503);
        }
        $v = $r->validate(['year' => 'required|integer|between:1347,1600']);
        $year = (int) $v['year'];
        try {
            $result = $source->fetch($year);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 503);
        }
        $existing = DB::table('payroll_holidays')->where('year', $year)->get()
            ->keyBy(fn ($h) => sprintf('%02d/%02d', $h->month, $h->day));
        $days = array_map(function ($d) use ($existing) {
            $record = $existing->get(sprintf('%02d/%02d', $d['month'], $d['day']));

            return $d + ['exists' => $record !== null, 'current_occasion' => $record->occasion ?? null,
                'occasion_changed' => $record !== null && (string) $record->occasion !== $d['title']];
        }, $result['days']);

        return response()->json(['year' => $year, 'days' => $days, 'fingerprint' => $result['fingerprint'],
            'source' => IranHolidaySource::SOURCE, 'offline' => $result['offline']]);
    }

    public function importHolidays(Request $r, IranHolidaySource $source)
    {
        $this->guard($r, true);
        if (! $this->holidayOccasionReady()) {
            return response()->json(['message' => self::HOLIDAY_SCHEMA_MESSAGE], 503);
        }
        $v = $r->validate(['year' => 'required|integer|between:1347,1600', 'fingerprint' => 'required|string|size:64|regex:/^[a-f0-9]{64}$/']);
        $year = (int) $v['year'];
        try {
            $result = $source->fetch($year);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 503);
        }
        if (! hash_equals($result['fingerprint'], $v['fingerprint'])) {
            return response()->json(['message' => 'اطلاعات منبع تغییر کرده است. پیش‌نمایش را دوباره دریافت کنید.'], 409);
        }
        [$count, $updated] = DB::transaction(function () use ($year, $result, $r) {
            $existing = DB::table('payroll_holidays')->where('year', $year)->lockForUpdate()->get()
                ->keyBy(fn ($h) => sprintf('%02d/%02d', $h->month, $h->day));
            $count = 0;
            $updated = 0;
            foreach ($result['days'] as $day) {
                if ($day['estimate']) {
                    continue;
                }
                $record = $existing->get(sprintf('%02d/%02d', $day['month'], $day['day']));
                if ($record) {
                    if ((string) $record->occasion !== $day['title']) {
                        DB::table('payroll_holidays')->where('id', $record->id)->update(['occasion' => $day['title'], 'updated_at' => now()]);
                        $updated++;
                    }
                    continue;
                }
                DB::table('payroll_holidays')->insert(['year' => $year, 'month' => $day['month'], 'day' => $day['day'],
                    'occasion' => $day['title'], 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
                $count++;
            }
            app(AuditService::class)->record('payroll.holidays.imported', $r->user(), null, ['year' => $year, 'count' => $count,
                'updated' => $updated, 'source' => IranHolidaySource::SOURCE, 'offline' => $result['offline']]);

            return [$count, $updated];
        });

        return response()->json(['count' => $count, 'updated' => $updated]);
    }

    private const HOLIDAY_SCHEMA_MESSAGE = 'ساختار مناسبت تعطیلات هنوز به‌روز نشده است. ابتدا به‌روزرسانی پایگاه داده را انجام دهید.';

    private function holidayOccasionReady(): bool
    {
        return Schema::hasColumn('payroll_holidays', 'occasion');
    }

    public function link(Request $r, LegacyPayrollUsers $users)
    {
        $this->guard($r);
        abort_unless($users->authorized($r->user()), 403);
        $v = $r->validate(['legacy_id' => 'required|integer|min:1']);

        return response()->json(['status' => $users->import($r->user(), $v['legacy_id'])]);
    }

    public function saveAnnualSalaries(Request $r, PayrollWriter $writer)
    {
        $this->guard($r, true);
        $v = $r->validate(['user_id' => 'required|integer|exists:users,id', 'year' => 'required|integer|between:1300,1600',
            'rows' => 'required|array|min:1|max:12', 'rows.*.month' => 'required|integer|distinct|between:1,12',
            'rows.*.revision' => 'required|integer|min:0', 'rows.*.payload' => 'required|array']);
        $person = $this->people()->findOrFail($v['user_id']);
        $rows = [];
        foreach ($v['rows'] as $row) {
            $payloadRequest = Request::create('/', 'POST', ['payload' => $row['payload']]);
            $rows[] = [$row['month'], $row['revision'], $this->payload($payloadRequest, 'salary')];
        }
        DB::transaction(function () use ($writer, $r, $person, $v, $rows) {
            User::whereKey($person->id)->lockForUpdate()->firstOrFail();
            foreach ($rows as [$month, $revision, $payload]) {
                $writer->save($r->user(), $person, $v['year'], $month, 0, 'salary', $payload, $revision);
            }
        });

        return back()->with('success', 'دستمزد ماه‌های انتخاب‌شده ذخیره شد.');
    }

    public function saveEntry(Request $r, PayrollWriter $writer, PayrollCalendar $calendar)
    {
        $this->guard($r, true);
        $v = $r->validate(['user_id' => 'required|integer|exists:users,id', 'year' => 'required|integer|between:1300,1600',
            'month' => 'required|integer|between:1,12', 'day' => 'required|integer|between:0,31',
            'kind' => 'required|in:salary,summary,attendance', 'revision' => 'nullable|integer|min:0', 'payload' => 'required|array']);
        $kind = $v['kind'];
        $day = (int) $v['day'];
        if (($kind === 'attendance' && ($day < 1 || $day > count($calendar->days($v['year'], $v['month'])))) || ($kind !== 'attendance' && $day !== 0)) {
            throw ValidationException::withMessages(['day' => 'روز انتخاب‌شده معتبر نیست.']);
        }
        $payload = $this->payload($r, $kind);
        $writer->save($r->user(), $this->people()->findOrFail($v['user_id']), $v['year'], $v['month'], $day, $kind, $payload, $v['revision'] ?? null);

        return back()->with('success', 'اطلاعات دوره ذخیره شد.');
    }

    private function payload(Request $r, string $kind): array
    {
        $fields = match ($kind) {
            'salary' => ['Type', 'Base', 'Saati', 'Maskan', 'Bon', 'RoundTrip', 'Marriage', 'Children', 'Sanavat', 'Reward', 'BimeTakmili', 'BimeDastmozd', 'BimeMazaya', 'Karkard', 'KarkardBime'],
            'summary' => ['OverTime', 'UnderTime', 'Mission', 'Leave'],
            default => ['Enter', 'Left', 'Leave', 'Home', 'Lunch'],
        };
        $rules = [];
        foreach ($fields as $field) {
            $rules['payload.'.$field] = match (true) {
                $kind === 'salary' && $field === 'Type' => 'required|integer|between:1,5',
                $kind === 'salary' => 'required|integer|min:0|max:1000000000000',
                $kind === 'summary' => 'required|integer|min:0|max:500000',
                $field === 'Lunch' => 'required|integer|between:0,24',
                $field === 'Enter' => ['nullable', 'string', 'regex:/^(?:[01]\d|2[0-3]):[0-5]\d$|^\*{1,2}$/'],
                default => ['nullable', 'string', 'regex:/^(?:[01]\d|2[0-3]):[0-5]\d$/'],
            };
        }
        $v = $r->validate($rules);

        return array_intersect_key($v['payload'], array_flip($fields));
    }

    public function publish(Request $r, PayrollWriter $writer)
    {
        $this->guard($r, true);
        $v = $r->validate(['user_id' => 'required|integer|exists:users,id', 'year' => 'required|integer|between:1300,1600', 'month' => 'required|integer|between:1,12', 'reviewed' => 'accepted']);
        $writer->publish($r->user(), $this->people()->findOrFail($v['user_id']), $v['year'], $v['month']);

        return back()->with('success', 'فیش بررسی‌شده برای کارمند منتشر شد.');
    }

    public function movement(Request $r)
    {
        $this->guard($r, true);
        $v = $r->validate(['user_id' => 'required|integer|exists:users,id', 'year' => 'required|integer|between:1300,1600',
            'month' => 'required|integer|between:1,12', 'kind' => 'required|in:transaction,loan,payment',
            'amount' => 'required|integer|min:1|max:1000000000000', 'note' => 'required|string|max:500', 'request_key' => 'required|uuid']);
        $person = $this->people()->findOrFail($v['user_id']);
        DB::transaction(function () use ($r, $v, $person) {
            User::whereKey($person->id)->lockForUpdate()->firstOrFail();
            $key = 'movement:'.$v['request_key'];
            $payload = ['Amount' => (int) $v['amount'], 'Coment' => $v['note']];
            $prior = PayrollEntry::where('record_key', $key)->first();
            if ($prior) {
                abort_unless($prior->user_id == $person->id && $prior->kind === $v['kind'] && $prior->payload === $payload, 409);

                return;
            }
            if ($v['kind'] === 'loan' && Payslip::where('user_id', $person->id)->where('year', $v['year'])->where('month', $v['month'])->exists()) {
                throw ValidationException::withMessages(['period' => 'کسورات دوره منتشرشده قابل تغییر نیست.']);
            }
            $entry = PayrollEntry::create(['record_key' => $key, 'user_id' => $person->id, 'year' => $v['year'], 'month' => $v['month'],
                'day' => 0, 'kind' => $v['kind'], 'payload' => $payload, 'updated_by' => $r->user()->id]);
            app(AuditService::class)->record('payroll.movement.created', $entry, null, ['kind' => $v['kind']]);
        });

        return back()->with('success', 'تراکنش ثبت شد.');
    }

    public function saveAttendance(Request $r, PayrollWriter $writer, PayrollCalendar $calendar)
    {
        $this->guard($r, true);
        $v = $r->validate(['user_id' => 'required|integer|exists:users,id', 'year' => 'required|integer|between:1300,1600',
            'month' => 'required|integer|between:1,12', 'revision' => 'required|integer|min:0', 'rows' => 'present|array|max:31', 'preview' => 'required|array:OverTime,UnderTime,Leave,Mission', 'preview.*' => 'required|integer|min:0',
            'rows.*.day' => 'required|integer|distinct|between:1,31', 'rows.*.revision' => 'required|integer|min:0',
            'rows.*.payload' => 'required|array']);
        $person = $this->people()->findOrFail($v['user_id']);
        $count = count($calendar->days($v['year'], $v['month']));
        $rows = [];
        foreach ($v['rows'] as $row) {
            if ($row['day'] > $count) {
                throw ValidationException::withMessages(['rows' => 'روز انتخاب‌شده در این ماه وجود ندارد.']);
            }
            $payload = Validator::make($row['payload'], [
                'Enter' => ['nullable', 'string', 'regex:/^(?:[01]\d|2[0-3]):[0-5]\d$|^\*{1,2}$/'],
                'Left' => ['nullable', 'string', 'regex:/^(?:[01]\d|2[0-3]):[0-5]\d$/'],
                'Leave' => ['nullable', 'string', 'regex:/^(?:[01]\d|2[0-3]):[0-5]\d$/'],
                'Home' => ['nullable', 'string', 'regex:/^(?:[01]\d|2[0-3]):[0-5]\d$/'],
                'Lunch' => 'required|integer|between:0,24',
            ])->validate();
            $rows[] = [$row['day'], $row['revision'], $payload];
        }
        DB::transaction(function () use ($rows, $writer, $r, $person, $v, $calendar) {
            User::whereKey($person->id)->lockForUpdate()->firstOrFail();
            foreach ($rows as [$day, $revision, $payload]) {
                $writer->save($r->user(), $person, $v['year'], $v['month'], $day, 'attendance', $payload, $revision);
            }
            $summary = $this->calculateSummary($person, $v, $calendar);
            if ($summary != array_map('intval', $v['preview'])) {
                throw ValidationException::withMessages(['rows' => 'خلاصه کارکرد تغییر کرده است. دوره را دوباره باز کنید.']);
            }
            $writer->save($r->user(), $person, $v['year'], $v['month'], 0, 'summary', $summary, $v['revision']);
        });

        return back()->with('success', 'ساعت کاری و خلاصه کارکرد ذخیره شدند.');
    }

    public function export(Request $r, AttendanceWorkbook $book, PayrollCalendar $calendar)
    {
        $this->guard($r, true);
        $v = $r->validate(['year' => 'required|integer|between:1300,1600', 'month' => 'required|integer|between:1,12', 'user_id' => 'nullable|integer|exists:users,id']);
        $people = $this->people()->when($v['user_id'] ?? null, fn ($q, $id) => $q->whereKey($id))->orderBy('name')->get(['id', 'name']);
        abort_if(! $people->count(), 422);
        $entries = PayrollEntry::whereIn('user_id', $people->pluck('id'))->where('year', $v['year'])->where('month', $v['month'])
            ->where('kind', 'attendance')->get()->keyBy(fn ($e) => $e->user_id.':'.$e->day);
        $rows = [];
        foreach ($people as $person) {
            foreach ($calendar->days($v['year'], $v['month']) as $day) {
                $p = $entries->get($person->id.':'.$day['day'])?->payload ?? [];
                $rows[] = [$person->id, $person->name, $day['date'], $p['Enter'] ?? '', $p['Left'] ?? '', $p['Leave'] ?? '', $p['Home'] ?? '', $p['Lunch'] ?? ''];
            }
        }
        $path = $book->write($rows);

        return response()->download($path, "attendance-{$v['year']}-{$v['month']}.xlsx")->deleteFileAfterSend(true)
            ->header('Cache-Control', 'private, no-store');
    }

    public function import(Request $r, AttendanceWorkbook $book, PayrollCalendar $calendar, PayrollWriter $writer)
    {
        $this->guard($r, true);
        $v = $r->validate(['file' => 'required|file|max:10240|extensions:xlsx', 'year' => 'required|integer|between:1300,1600',
            'month' => 'required|integer|between:1,12', 'overwrite' => 'required|boolean']);
        $days = count($calendar->days($v['year'], $v['month']));
        $people = $this->people()->get()->keyBy('id');
        $prepared = [];
        $seen = [];
        $digits = ['۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9', '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9'];
        foreach ($book->read($r->file('file')->getRealPath()) as $i => $row) {
            [$id, , $date, $enter, $left, $leave, $home, $lunch] = array_map(fn ($x) => strtr($x, $digits), $row);
            if (ctype_digit($date) && (int) $date >= 30000 && (int) $date <= 200000) {
                $calendarDate = IntlCalendar::createInstance('Asia/Tehran', 'fa_IR@calendar=persian');
                $timestamp = (new DateTimeImmutable('1899-12-30 12:00:00 UTC'))->modify('+'.(int) $date.' days')->getTimestamp();
                $calendarDate->setTime($timestamp * 1000);
                $date = sprintf('%04d/%02d/%02d', $calendarDate->get(IntlCalendar::FIELD_YEAR),
                    $calendarDate->get(IntlCalendar::FIELD_MONTH) + 1, $calendarDate->get(IntlCalendar::FIELD_DATE));
            }
            $excelTime = function (string $value): string {
                if ($value !== '' && is_numeric($value) && (float) $value >= 0 && (float) $value < 1) {
                    $minutes = (int) round((float) $value * 1440) % 1440;

                    return sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
                }

                return $value;
            };
            $enter = $excelTime($enter);
            $left = $excelTime($left);
            $leave = $excelTime($leave);
            $home = $excelTime($home);
            if ($enter === '' && $left === '' && $leave === '' && $home === '' && $lunch === '') {
                continue;
            }
            $prefix = sprintf('%04d/%02d/', $v['year'], $v['month']);
            if (! ctype_digit($id) || ! $people->has((int) $id) || ! str_starts_with($date, $prefix)
                || ! preg_match('/^\d{4}\/\d{2}\/(\d{2})$/', $date, $match) || (int) $match[1] < 1 || (int) $match[1] > $days
                || ! preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$|^\*{1,2}$|^$/', $enter)
                || ! preg_match('/^$|^(?:[01]\d|2[0-3]):[0-5]\d$/', $left)
                || ! preg_match('/^$|^(?:[01]\d|2[0-3]):[0-5]\d$/', $leave)
                || ! preg_match('/^$|^(?:[01]\d|2[0-3]):[0-5]\d$/', $home)
                || ($lunch !== '' && (! ctype_digit($lunch) || (int) $lunch > 24))) {
                throw ValidationException::withMessages(['file' => 'اطلاعات ردیف '.($i + 2).' معتبر نیست؛ شناسه، تاریخ و ساعت‌ها را بررسی کنید.']);
            }
            $day = (int) $match[1];
            $key = $id.':'.$day;
            if (isset($seen[$key])) {
                throw ValidationException::withMessages(['file' => 'تاریخ تکراری برای یک کارمند در فایل وجود دارد.']);
            }
            $seen[$key] = true;
            $prepared[] = [$people->get((int) $id), $day, ['Enter' => $enter ?: null, 'Left' => $left ?: null, 'Leave' => $leave ?: null, 'Home' => $home ?: null, 'Lunch' => (int) $lunch]];
        }
        if (! $prepared) {
            throw ValidationException::withMessages(['file' => 'ردیف دارای ساعت کاری در فایل وجود ندارد.']);
        }
        DB::transaction(function () use ($prepared, $v, $writer, $r) {
            foreach ($prepared as [$person, $day, $payload]) {
                $existing = PayrollEntry::where('record_key', "attendance:{$person->id}:{$v['year']}:{$v['month']}:$day")->first();
                if ($existing && ! $v['overwrite']) {
                    throw ValidationException::withMessages(['file' => 'برخی روزها قبلاً ثبت شده‌اند. برای جایگزینی، گزینه مجوز جایگزینی را فعال کنید.']);
                }
                $writer->save($r->user(), $person, $v['year'], $v['month'], $day, 'attendance', $payload, $existing?->revision);
            }
        });

        return back()->with('success', count($prepared).' ردیف ساعت کاری وارد شد.');
    }

    private function calculateSummary(User $person, array $v, PayrollCalendar $calendar): array
    {
        $s = app(PayrollAccess::class)->settings();
        $schedule = app(PayrollWorkSchedule::class);
        if (! $schedule->valid($schedule->shift($s, 0, false))
            || ((int) $s->workweek_days === 6 && ! $schedule->valid($schedule->shift($s, 5, false)))) {
            throw ValidationException::withMessages(['shift' => 'ابتدا ساعت شروع، پایان و ناهار را در تنظیمات تعیین کنید.']);
        }
        $days = collect($calendar->days($v['year'], $v['month']))->keyBy('day');
        $holidays = DB::table('payroll_holidays')->where('year', $v['year'])->where('month', $v['month'])->where('is_active', true)->pluck('day')->map(fn ($d) => (int) $d)->all();
        $entries = PayrollEntry::where('user_id', $person->id)->where('year', $v['year'])->where('month', $v['month'])->where('kind', 'attendance')->get();
        $minutes = fn ($time) => $time && preg_match('/^(\d{1,3}):(\d{2})$/', (string) $time, $m) ? (int) $m[1] * 60 + (int) $m[2] : 0;
        $delta = $offDayOvertime = $leave = $mission = 0;
        foreach ($entries as $entry) {
            $p = $entry->payload;
            if (($p['Enter'] ?? '') === '*') {
                $leave++;

                continue;
            }
            if (($p['Enter'] ?? '') === '**') {
                $mission++;

                continue;
            }
            if (! $days->has($entry->day)) {
                continue;
            }
            if (empty($p['Enter']) xor empty($p['Left'])) {
                throw ValidationException::withMessages(['day' => 'ورود و خروج روز '.$entry->day.' را کامل کنید.']);
            }
            if (empty($p['Enter'])) {
                continue;
            }
            $shift = $schedule->shift($s, $days[$entry->day]['weekday'], in_array($entry->day, $holidays, true));
            $lunch = (int) ($shift['lunch'] ?? $s->lunch_minutes);
            $worked = $minutes($p['Left']) - $minutes($p['Enter']) - $minutes($p['Leave'] ?? '') + $minutes($p['Home'] ?? '') - (int) ($p['Lunch'] ?? 0) * $lunch;
            if ($worked < 0) {
                throw ValidationException::withMessages(['day' => 'ساعت‌های روز '.$entry->day.' را بررسی کنید؛ بازه منفی است.']);
            }
            if ($shift === null) {
                $offDayOvertime += $worked;
            } else {
                $required = (int) $shift['end'] - (int) $shift['start'] - (int) $shift['lunch'];
                $delta += $worked - $required;
            }
        }
        if ($entries->isEmpty()) {
            throw ValidationException::withMessages(['day' => 'برای محاسبه، ابتدا ساعت کاری ثبت کنید.']);
        }
        return ['OverTime' => $offDayOvertime + max(0, $delta), 'UnderTime' => max(0, -$delta), 'Leave' => $leave, 'Mission' => $mission];
    }
}
