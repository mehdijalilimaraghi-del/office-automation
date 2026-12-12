<?php

namespace App\Modules\Operations\Http\Controllers;

use App\Core\Audit\Models\AuditLog;
use App\Core\Audit\Services\AuditService;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Documents\Services\DocumentService;
use App\Modules\Operations\Models\Attendance;
use App\Modules\Operations\Models\EmployeeHistory;
use App\Modules\Operations\Models\EmployeeRecord;
use App\Modules\Operations\Models\LeaveAccount;
use App\Modules\Operations\Models\LeavePolicy;
use App\Modules\Operations\Services\HrService;
use App\Modules\Operations\Services\LeaveService;
use App\Modules\Operations\Services\OperationsAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;

final class HrController extends Controller
{
    private function guard(Request $r, bool $staff = false): void
    {
        app(OperationsController::class)->guard($r);
        abort_unless(Schema::hasTable('hr_employee_records'), 503, 'ساختار منابع انسانی هنوز به‌روز نشده است.');
        if ($staff) {
            abort_unless(app(OperationsAccess::class)->staff($r->user(), 'hr'), 403);
        }
    }

    public function me(Request $r)
    {
        $this->guard($r);

        return $this->employee($r, $r->user());
    }

    public function index(Request $r)
    {
        $this->guard($r, true);
        $v = $r->validate(['q' => 'nullable|string|max:150']);
        $users = User::operational()->leftJoin('hr_employee_records as employee', 'employee.user_id', '=', 'users.id')->when($v['q'] ?? null, fn ($q, $v) => $q->where(fn ($q) => $q->where('users.name', 'like', '%'.str_replace(['[', '%', '_'], ['[[]', '[%]', '[_]'], $v).'%')->orWhere('employee.personnel_code', $v)))->orderBy('users.name')->paginate(25, ['users.id', 'users.name', 'users.status', 'employee.id as record_id', 'employee.personnel_code', 'employee.employment_status'])->withQueryString();

        return Inertia::render('Operations/Hr/Index', ['employees' => $users, 'filters' => $v]);
    }

    public function employee(Request $r, User $employee)
    {
        $this->guard($r);
        $staff = app(OperationsAccess::class)->staff($r->user(), 'hr');
        abort_unless($r->user()->id === $employee->id || $staff, 404);
        $record = EmployeeRecord::where('user_id', $employee->id)->first();
        $records = Attendance::where('user_id', $employee->id)->orderByDesc('checked_in_at')->paginate(15)->withQueryString();

        return Inertia::render('Operations/Hr/Employee', ['employee' => $employee->only(['id', 'name', 'status']), 'departments' => $employee->departments()->get(['departments.id', 'departments.name']), 'positions' => $employee->positions()->wherePivot('is_active', true)->with('department:id,name')->get(['positions.id', 'positions.name', 'positions.department_id']), 'record' => $record, 'privateData' => $record?->private_data, 'canManage' => $staff, 'attendance' => $records, 'openAttendance' => Attendance::where('user_id', $employee->id)->whereNull('checked_out_at')->first(), 'leaveAccounts' => LeaveAccount::where('user_id', $employee->id)->with('policy')->get(), 'leavePolicies' => LeavePolicy::where('is_active', true)->get(), 'documents' => $record ? $record->documents()->with('document')->get()->map(fn ($l) => ['id' => $l->document_id, 'title' => $l->document?->title]) : [], 'history' => $record ? AuditLog::where('auditable_type', EmployeeRecord::class)->where('auditable_id', $record->id)->latest('id')->limit(20)->get(['id', 'event', 'created_at']) : []]);
    }

    public function history(Request $r, User $employee)
    {
        $this->guard($r);
        abort_unless($r->user()->id === $employee->id || app(OperationsAccess::class)->staff($r->user(), 'hr'), 404);
        $record = EmployeeRecord::where('user_id', $employee->id)->firstOrFail();
        $entries = EmployeeHistory::where('record_id', $record->id)->with('actor:id,name')->latest('revision')->paginate(10)->withQueryString();
        $entries->through(fn ($entry) => ['id' => $entry->id, 'revision' => $entry->revision, 'actor' => $entry->actor?->name, 'created_at' => $entry->created_at, 'snapshot' => $entry->snapshot]);

        return Inertia::render('Operations/Hr/History', ['employee' => $employee->only(['id', 'name']), 'entries' => $entries]);
    }

    public function saveEmployee(Request $r, User $employee, HrService $service)
    {
        $this->guard($r, true);
        abort_unless(User::operational()->whereKey($employee->id)->exists(), 422);
        $v = $r->validate(['revision' => 'required|integer|min:1', 'personnel_code' => 'required|string|max:50', 'employment_type' => 'required|in:permanent,fixed_term,contractor,intern,other', 'employment_status' => 'required|in:prehire,active,suspended,terminated', 'started_on' => 'nullable|date_format:Y-m-d', 'contract_ends_on' => 'nullable|date_format:Y-m-d', 'private_data' => 'present|array', 'private_data.national_id' => 'nullable|string|regex:/\A[0-9]{10}\z/', 'private_data.birth_date' => 'nullable|date_format:Y-m-d|before_or_equal:today', 'private_data.emergency_name' => 'nullable|string|max:255', 'private_data.emergency_phone' => 'nullable|string|max:30', 'private_data.address' => 'nullable|string|max:2000', 'private_data.notes' => 'nullable|string|max:10000']);
        $service->save($r->user(), $employee, $v);

        return back()->with('success', 'پروندهٔ پرسنلی ذخیره شد.');
    }

    public function upload(Request $r, User $employee, DocumentService $documents)
    {
        $this->guard($r, true);
        $record = EmployeeRecord::where('user_id', $employee->id)->firstOrFail();
        $v = $r->validate(['revision' => 'required|integer|min:1', 'title' => 'required|string|max:255', 'file' => 'required|file|max:10240|mimes:pdf,png,jpg,jpeg,webp,doc,docx']);
        abort_if($record->revision !== (int) $v['revision'], 409);
        $documents->create(['title' => $v['title']], $r->file('file'), $r->user(), $record, 'employment');

        return back()->with('success', 'مدرک خصوصی پرونده ثبت شد.');
    }

    public function punch(Request $r, HrService $service)
    {
        $this->guard($r);
        $v = $r->validate(['request_key' => 'required|uuid', 'direction' => 'required|in:in,out']);
        $service->punch($r->user(), $v['direction'] === 'out', $v['request_key']);

        return back()->with('success', 'زمان حضور ثبت شد.');
    }

    public function correctAttendance(Request $r, User $employee, HrService $service, ?Attendance $attendance = null)
    {
        $this->guard($r, true);
        $v = $r->validate(['revision' => ($attendance ? 'required' : 'nullable').'|integer|min:1', 'request_key' => 'required|uuid', 'checked_in_at' => 'required|date_format:Y-m-d\TH:i:s', 'checked_out_at' => 'nullable|date_format:Y-m-d\TH:i:s', 'reason' => 'required|string|max:2000']);
        $service->correct($r->user(), $employee, $v, $attendance);

        return back()->with('success', 'اصلاح حضور با سابقه و دلیل ثبت شد.');
    }

    public function policies(Request $r)
    {
        $this->guard($r, true);

        return Inertia::render('Operations/Hr/Policies', ['policies' => LeavePolicy::orderBy('name')->get(), 'canManage' => app(OperationsAccess::class)->manager($r->user(), 'hr')]);
    }

    public function savePolicy(Request $r, ?LeavePolicy $policy = null)
    {
        $this->guard($r, true);
        abort_unless(app(OperationsAccess::class)->manager($r->user(), 'hr'), 403);
        $v = $r->validate(['name' => 'required|string|max:150', 'deducts_balance' => 'required|boolean', 'day_minutes' => 'required|integer|min:1|max:1440', 'is_active' => 'required|boolean']);
        if ($policy) {
            $policy->update($v);
        } else {
            $policy = LeavePolicy::create($v);
        }app(AuditService::class)->record('hr.leave_policy.saved', $policy, null, ['name' => $policy->name, 'day_minutes' => $policy->day_minutes]);

        return back()->with('success', 'نوع مرخصی ذخیره شد.');
    }

    public function adjustBalance(Request $r, User $employee, LeaveService $service)
    {
        $this->guard($r, true);
        $v = $r->validate(['policy_id' => 'required|integer|exists:hr_leave_policies,id', 'delta_minutes' => 'required|integer|between:-1000000,1000000', 'reason' => 'required|string|max:2000', 'request_key' => 'required|uuid']);
        $service->adjust($r->user(), $employee, $v['policy_id'], $v['delta_minutes'], $v['reason'], $v['request_key']);

        return back()->with('success', 'اصلاح مانده با سند مستقل ثبت شد.');
    }

    public function ledger(Request $r, User $employee)
    {
        $this->guard($r);
        abort_unless($r->user()->id === $employee->id || app(OperationsAccess::class)->staff($r->user(), 'hr'), 404);

        return Inertia::render('Operations/Hr/LeaveLedger', ['employee' => $employee->only(['id', 'name']), 'entries' => DB::table('hr_leave_entries')->join('hr_leave_accounts as account', 'account.id', '=', 'hr_leave_entries.account_id')->join('hr_leave_policies as policy', 'policy.id', '=', 'account.policy_id')->where('account.user_id', $employee->id)->orderByDesc('hr_leave_entries.id')->paginate(25, ['hr_leave_entries.id', 'hr_leave_entries.kind', 'hr_leave_entries.delta_minutes', 'hr_leave_entries.reason', 'hr_leave_entries.created_at', 'policy.name as policy_name'])->withQueryString()]);
    }
}
