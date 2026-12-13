<?php

namespace App\Modules\Sales\Http\Controllers;

use App\Core\Departments\Models\Department;
use App\Core\ExternalParties\Models\ExternalContact;
use App\Core\ExternalParties\Models\ExternalOrganization;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Sales\Models\Customer;
use App\Modules\Sales\Models\Opportunity;
use App\Modules\Sales\Models\SalesDocument;
use App\Modules\Sales\Models\SalesSetting;
use App\Modules\Sales\Services\SalesAccess;
use App\Modules\Sales\Services\SalesCalculator;
use App\Modules\Sales\Services\SalesDocumentService;
use App\Modules\Sales\Services\SalesSettingsService;
use App\Modules\Tasks\Actions\CreateTaskAction;
use App\Modules\Tasks\Actions\CreateTaskReminderAction;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class SalesController extends Controller
{
    public function __construct(private SalesAccess $access, private SalesDocumentService $documents) {}

    private function staff(Request $r): void
    {
        abort_unless($this->access->staff($r->user()), 403);
    }

    public function index(Request $r)
    {
        $u = $r->user();
        $staff = $this->access->staff($u);
        $ids = $staff ? $this->access->customers($u)->select('id') : null;

        return Inertia::render('Sales/Index', ['staff' => $staff, 'admin' => $this->access->admin($u), 'summary' => $staff ? ['customers' => $this->access->customers($u)->count(), 'opportunities' => Opportunity::whereIn('customer_id', $ids)->whereNotIn('stage', ['won', 'lost'])->count(), 'quotations' => SalesDocument::whereIn('customer_id', $ids)->where('kind', 'quotation')->count(), 'invoices' => SalesDocument::whereIn('customer_id', $ids)->where('kind', 'invoice')->count()] : null, 'reviewed' => $this->access->participated($u)->latest('updated_at')->limit(20)->get(), 'pending' => $this->access->pending($u)->latest('submitted_at')->limit(25)->get(['id', 'kind', 'subject', 'total_rial', 'currency', 'submitted_at']), 'followups' => $staff ? $this->access->followups($u)->orderBy('next_at')->limit(20)->get(['id', 'customer_id', 'title', 'next_at']) : [], 'recent' => $staff ? SalesDocument::whereIn('customer_id', $ids)->latest('updated_at')->limit(10)->get() : []]);
    }

    public function settings(Request $r)
    {
        abort_unless($this->access->admin($r->user()), 403);

        return Inertia::render('Sales/Settings', ['settings' => SalesSetting::findOrFail(1), 'departments' => Department::where('is_active', true)->with('manager:id,name')->get(['id', 'name', 'manager_id']), 'users' => User::operational()->where('status', 'active')->with('departments:id,name')->get(['id', 'name'])]);
    }

    public function saveSettings(Request $r, SalesSettingsService $settings)
    {
        $settings->save($r->all(), $r->user());

        return back()->with('success', 'تنظیمات فروش ذخیره شد.');
    }

    public function customers(Request $r)
    {
        $this->staff($r);
        $search = mb_substr(trim((string) $r->query('search', '')), 0, 100);

        return Inertia::render('Sales/Customers', ['customers' => $this->access->customers($r->user())->with('owner:id,name')->when($search, fn ($q) => $q->where('name', 'like', '%'.str_replace(['%', '_', '['], ['[%]', '[_]', '[[]'], $search).'%'))->latest('id')->paginate(25)->withQueryString(), 'search' => $search]);
    }

    public function customerForm(Request $r, ?Customer $customer = null)
    {
        $this->staff($r);
        if ($customer) {
            abort_unless($this->access->customer($r->user(), $customer), 403);
        }

        return Inertia::render('Sales/CustomerForm', ['customer' => $customer, 'organizations' => ExternalOrganization::orderBy('name')->get(['id', 'name']), 'contacts' => ExternalContact::orderBy('name')->get(['id', 'name', 'external_organization_id']), 'users' => $this->staffUsers()]);
    }

    private function staffUsers()
    {
        $s = $this->access->configuration();
        $d = Department::find($s['department_id']);

        return User::operational()->where('status', 'active')->where(function ($q) use ($s, $d) {
            $q->where('id', $d?->manager_id)->orWhere(function ($q) use ($s, $d) {
                $q->whereIn('id', $s['delegates'])->whereHas('departments', fn ($departments) => $departments->where('departments.id', $d?->id));
            });
        })->get(['id', 'name']);
    }

    public function saveCustomer(Request $r, ?Customer $customer = null)
    {
        $this->staff($r);
        if ($customer) {
            abort_unless($this->access->customer($r->user(), $customer), 403);
        }
        $data = $r->validate(['external_organization_id' => 'nullable|integer|exists:external_organizations,id', 'external_contact_id' => 'nullable|integer|exists:external_contacts,id', 'owner_id' => 'required|integer|exists:users,id', 'national_id' => 'nullable|regex:/^[0-9]{10,11}$/', 'economic_code' => 'nullable|string|max:30', 'postal_code' => 'nullable|regex:/^[0-9]{10}$/', 'billing_address' => 'nullable|string|max:4000', 'is_active' => 'required|boolean']);
        if (empty($data['external_organization_id']) && empty($data['external_contact_id'])) {
            throw ValidationException::withMessages(['external_contact_id' => 'سازمان یا شخص موجود را انتخاب کنید.']);
        }
        $owner = User::operational()->findOrFail($data['owner_id']);
        if (! $this->access->staff($owner)) {
            throw ValidationException::withMessages(['owner_id' => 'مسئول باید دسترسی فعال فروش داشته باشد.']);
        }
        $data += ['external_organization_id' => null, 'external_contact_id' => null];
        $org = empty($data['external_organization_id']) ? null : ExternalOrganization::findOrFail($data['external_organization_id']);
        $contact = empty($data['external_contact_id']) ? null : ExternalContact::findOrFail($data['external_contact_id']);
        if ($org && $contact && (int) $contact->external_organization_id !== $org->id) {
            throw ValidationException::withMessages(['external_contact_id' => 'مخاطب متعلق به سازمان انتخاب‌شده نیست.']);
        }
        $existing = Customer::query()->when($org, fn ($q) => $q->where('external_organization_id', $org->id), fn ($q) => $q->whereNull('external_organization_id')->where('external_contact_id', $contact->id))->when($customer, fn ($q) => $q->where('id', '<>', $customer->id))->exists();
        if ($existing) {
            throw ValidationException::withMessages(['customer' => 'این مشتری قبلاً ثبت شده است.']);
        }
        if (! $customer) {
            $unit = $this->access->configuration()['department_id'];
            if (! $unit) {
                throw ValidationException::withMessages(['customer' => 'ابتدا واحد مسئول فروش را در تنظیمات انتخاب کنید.']);
            }$customer = new Customer(['department_id' => $unit]);
        }
        $customer->fill($data + ['name' => $org?->name ?? $contact->name]);
        $customer->save();

        return to_route('sales.customers.show', $customer)->with('success', 'پروندهٔ مشتری ذخیره شد.');
    }

    public function customerShow(Request $r, Customer $customer)
    {
        abort_unless($this->access->customer($r->user(), $customer), 403);
        $focus = $r->validate(['activity' => 'nullable|integer|min:1']);
        $page = null;
        if (! empty($focus['activity']) && ! $r->has('page')) {
            abort_unless($customer->activities()->whereKey($focus['activity'])->exists(), 404);
            $page = intdiv($customer->activities()->where('id', '>', $focus['activity'])->count(), 15) + 1;
        }
        $activities = $customer->activities()->with(['task:id,title,status,created_by,assignee_id,department_id,project_id,section_id'])->latest('id')->paginate(15, ['*'], 'page', $page)->withQueryString()->through(function ($a) use ($r) {
            $out = $a->toArray();
            $out['task'] = $a->task && Gate::forUser($r->user())->allows('view', $a->task) ? $a->task->only(['id', 'title', 'status']) : null;

            return $out;
        });

        return Inertia::render('Sales/CustomerShow', ['callHistory'=>app(\App\Modules\Intelligence\Services\CrmCalls::class)->history($r->user(),$customer),'customer' => $customer->load(['organization', 'contact', 'owner:id,name']), 'activities' => $activities, 'opportunities' => $customer->opportunities()->latest('id')->get(), 'documents' => $customer->documents()->latest('id')->limit(25)->get(), 'users' => $this->staffUsers(), 'currency' => $this->access->configuration()['currency']]);
    }

    public function activity(Request $r, Customer $customer, CreateTaskAction $create, CreateTaskReminderAction $reminders)
    {
        abort_unless($this->access->customer($r->user(), $customer), 403);
        $data = $r->validate(['kind' => 'required|in:call,email,meeting,note', 'title' => 'required|string|max:255', 'note' => 'nullable|string|max:10000', 'next_at' => 'nullable|date|after:now', 'assignee_id' => 'nullable|integer|exists:users,id']);
        DB::transaction(function () use ($data, $customer, $r, $create, $reminders) {
            $task = null;
            if (! empty($data['next_at'])) {
                $assignee = User::operational()->findOrFail($data['assignee_id'] ?? $customer->owner_id);
                if (! $this->access->staff($assignee)) {
                    throw ValidationException::withMessages(['assignee_id' => 'مسئول پیگیری باید دسترسی فعال فروش داشته باشد.']);
                }
                $description = ($data['note'] ?? '')."\n\nمشتری: ".$customer->name."\n".route('sales.customers.show', $customer);
                $task = $create->execute(['title' => $data['title'], 'description' => $description, 'department_id' => $customer->department_id, 'assignee_id' => $assignee->id, 'due_date' => $data['next_at']], $r->user());
                $reminders->execute($task, $assignee, $r->user(), $data['title'], $data['next_at'], $data['note'] ?? null);
            }
            $customer->activities()->create(['created_by' => $r->user()->id, 'kind' => $data['kind'], 'title' => $data['title'], 'note' => $data['note'] ?? null, 'next_at' => $data['next_at'] ?? null, 'task_id' => $task?->id]);
        });

        return back()->with('success', 'ارتباط و پیگیری ثبت شد.');
    }

    public function opportunity(Request $r, Customer $customer, ?Opportunity $opportunity = null)
    {
        abort_unless($this->access->customer($r->user(), $customer), 403);
        if ($opportunity) {
            abort_unless($opportunity->customer_id === $customer->id, 404);
        }$data = $r->validate(['title' => 'required|string|max:255', 'owner_id' => 'required|integer|exists:users,id', 'stage' => 'required|in:lead,qualified,proposal,negotiation,won,lost', 'estimated' => 'required|regex:/^[0-9]{1,12}(\.[0-9])?$/', 'expected_at' => 'nullable|date', 'outcome_note' => 'nullable|string|max:4000', 'revision' => 'required|integer|min:1']);
        if (! $this->access->staff(User::findOrFail($data['owner_id']))) {
            abort(422, 'مسئول فروش معتبر نیست.');
        }if (in_array($data['stage'], ['won', 'lost'], true) && ! filled($data['outcome_note'] ?? null)) {
            throw ValidationException::withMessages(['outcome_note' => 'نتیجهٔ فرصت را توضیح دهید.']);
        }$s = $this->access->configuration();
        $data['estimated_rial'] = app(SalesCalculator::class)->money($data['estimated'], $s['currency']);
        unset($data['estimated']);
        DB::transaction(function () use ($opportunity, $data, $customer) {
            $o = $opportunity ? Opportunity::lockForUpdate()->findOrFail($opportunity->id) : new Opportunity(['customer_id' => $customer->id]);
            if ($opportunity) {
                abort_if($o->revision !== (int) $data['revision'], 409);
            }$data['revision'] = $opportunity ? $o->revision + 1 : 1;
            $o->fill($data)->save();
        });

        return back()->with('success', 'فرصت فروش ذخیره شد.');
    }
}
