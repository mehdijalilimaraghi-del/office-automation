<?php

declare(strict_types=1);

namespace App\Modules\Telephony\Http\Controllers;

use App\Core\CustomFields\Services\CustomFieldService;
use App\Core\ExternalParties\Models\ExternalContact;
use App\Core\ExternalParties\Models\ExternalDepartment;
use App\Core\ExternalParties\Models\ExternalOrganization;
use App\Core\ExternalParties\Services\ExternalPartyService;
use App\Core\ExternalParties\Services\PhoneIdentityService;
use App\Core\Settings\Services\SystemSettingsService;
use App\Core\ExternalParties\Services\PhonebookAccessService;
use App\Modules\Telephony\Services\TelephonyAccessService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

final class PhonebookController
{
    public function __construct(private readonly PhonebookAccessService $access) {}

    public function index(Request $request): Response
    {
        abort_unless($this->access->mayManage($request->user()), 403);
        $filters = $request->validate(['search' => ['nullable', 'string', 'max:80'], 'status' => ['nullable', 'in:active,inactive,all']]);
        $search = app(PhoneIdentityService::class)->digits(trim($filters['search'] ?? ''));
        $pattern = '%'.str_replace(['[', '%', '_'], ['[[]', '[%]', '[_]'], $search).'%';
        $unit = $this->access->department();
        $mayAssign = $this->access->mayAssign($request->user());
        $contacts = ExternalContact::query()->with(['organization:id,name', 'department:id,name'])
            ->when(($filters['status'] ?? 'active') !== 'all', fn ($query) => $query->where('status', $filters['status'] ?? 'active'))
            ->when($search !== '', fn ($query) => $query->where(fn ($query) => $query->where('name', 'like', $pattern)->orWhere('phone', 'like', $pattern)->orWhere('mobile', 'like', $pattern)->orWhereHas('organization', fn ($query) => $query->where('name', 'like', $pattern))))
            ->orderBy('name')->orderBy('id')->paginate(25, ['id', 'name', 'position', 'phone', 'mobile', 'external_organization_id', 'external_department_id', 'status'])->withQueryString();

        return Inertia::render('Telephony/Phonebook/Index', [
            'contacts' => $contacts, 'filters' => ['search' => $search, 'status' => $filters['status'] ?? 'active'],
            'responsibility' => [
                'department' => $unit?->only(['id', 'name']), 'canAssign' => $mayAssign,
                'user_id' => $this->access->responsibleId(),
                'members' => $mayAssign && $unit ? $unit->members()->operational()->where('status', 'active')->orderBy('name')->get(['users.id', 'users.name']) : [],
            ],
            'canManage' => app(TelephonyAccessService::class)->administers($request->user()),
        ]);
    }

    public function create(Request $request): Response
    {
        return $this->editor($request);
    }

    public function edit(Request $request, ExternalContact $contact): Response
    {
        return $this->editor($request, $contact);
    }

    private function editor(Request $request, ?ExternalContact $contact = null): Response
    {
        abort_unless($this->access->mayManage($request->user()), 403);
        $custom = app(CustomFieldService::class);

        return Inertia::render('Telephony/Phonebook/Edit', [
            'contact' => $contact ? array_replace($contact->only(['id', 'name', 'position', 'phone', 'mobile', 'extension', 'email', 'status']), [
                'external_organization_id' => $contact->external_organization_id === null ? null : (int) $contact->external_organization_id,
                'external_department_id' => $contact->external_department_id === null ? null : (int) $contact->external_department_id,
                'custom_fields' => $custom->values($contact),
            ]) : null,
            'organizations' => ExternalOrganization::query()->where(fn ($query) => $query->where('status', 'active')->orWhere('id', $contact?->external_organization_id))->orderBy('name')->get(['id', 'name', 'status']),
            'departments' => ExternalDepartment::query()->where(fn ($query) => $query->where('status', 'active')->orWhere('id', $contact?->external_department_id))->orderBy('name')->get(['id', 'name', 'external_organization_id', 'status'])->map(fn ($department) => ['id' => $department->id, 'name' => $department->name, 'external_organization_id' => (int) $department->external_organization_id, 'status' => $department->status]),
            'customFields' => $custom->definitions(ExternalContact::class),
        ]);
    }

    public function store(Request $request, ExternalPartyService $parties): RedirectResponse
    {
        abort_unless($this->access->mayManage($request->user()), 403);
        $parties->createContact($this->validated($request));

        return to_route('telephony.phonebook.index')->with('success', 'مخاطب در دفتر تلفن ثبت شد.');
    }

    public function update(Request $request, ExternalContact $contact, ExternalPartyService $parties): RedirectResponse
    {
        abort_unless($this->access->mayManage($request->user()), 403);
        $data = $this->validated($request, $contact);
        $parties->updatePhonebookContact($contact, $data);

        return to_route('telephony.phonebook.index')->with('success', 'اطلاعات مخاطب ذخیره شد.');
    }

    public function assign(Request $request): RedirectResponse
    {
        abort_unless($this->access->mayAssign($request->user()), 403);
        $unit = $this->access->department();
        abort_unless($unit, 422, 'ابتدا واحد مسئول دفتر تلفن را در تنظیمات سازمان مشخص کنید.');
        $data = $request->validate(['user_id' => ['present', 'nullable', 'integer']]);
        $id = $data['user_id'];
        if ($id !== null && ! $unit->members()->operational()->where('status', 'active')->where('users.id', $id)->exists()) {
            throw ValidationException::withMessages(['user_id' => 'مسئول باید از اعضای فعال همین واحد انتخاب شود.']);
        }
        DB::transaction(fn () => app(SystemSettingsService::class)->set([
            'organization.phonebook.department_id' => (string) $unit->id,
            'organization.phonebook.user_id' => $id === null ? null : (string) $id,
        ]));

        return back()->with('success', 'مسئول دفتر تلفن به‌روز شد.');
    }

    private function validated(Request $request, ?ExternalContact $contact = null): array
    {
        $phone = function (string $attribute, mixed $value, \Closure $fail): void {
            if ($value !== null && app(PhoneIdentityService::class)->normalize($value) === null) {
                $fail('شماره تلفن معتبر وارد کنید؛ هر فیلد فقط برای یک شماره است.');
            }
        };
        $data = $request->validate([
            'name' => ['required', 'string', 'max:190'], 'position' => ['nullable', 'string', 'max:190'],
            'external_organization_id' => ['present', 'nullable', 'integer', Rule::exists('external_organizations', 'id')->where(fn ($query) => $query->where('status', 'active')->orWhere('id', $contact?->external_organization_id))],
            'external_department_id' => ['present', 'nullable', 'integer', Rule::exists('external_departments', 'id')->where(fn ($query) => $query->where('external_organization_id', $request->integer('external_organization_id'))->where(fn ($query) => $query->where('status', 'active')->orWhere('id', $contact?->external_department_id)))],
            'phone' => ['nullable', 'required_without:mobile', 'string', 'max:50', $phone],
            'mobile' => ['nullable', 'required_without:phone', 'string', 'max:50', $phone],
            'extension' => ['nullable', 'string', 'regex:/\A[0-9]{1,10}\z/'],
            'email' => ['nullable', 'email', 'max:190'], 'status' => ['required', 'in:active,inactive'],
            'custom_fields' => ['present', 'array'],
        ], ['phone.required_without' => 'حداقل یک شماره تلفن یا همراه وارد کنید.', 'mobile.required_without' => 'حداقل یک شماره تلفن یا همراه وارد کنید.']);
        if ($data['external_department_id'] !== null && $data['external_organization_id'] === null) {
            throw ValidationException::withMessages(['external_department_id' => 'ابتدا سازمان مربوط به واحد را انتخاب کنید.']);
        }

        return $data;
    }
}
