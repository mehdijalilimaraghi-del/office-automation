<?php

namespace App\Http\Middleware;

use App\Core\Settings\Services\OrganizationDepartmentRoleService;
use App\Modules\Documents\Models\DepartmentArchiveSetting;
use App\Modules\Documents\Services\ArchiveAccessService;
use App\Modules\Email\Services\EmailAccess;
use App\Modules\Operations\Services\OperationsAccess;
use App\Modules\Planning\Services\MeetingAccess;
use App\Modules\Payroll\Services\PayrollAccess;
use App\Modules\Payroll\Services\LegacyPayrollUsers;
use App\Modules\Sales\Services\SalesAccess;
use App\Modules\Sales\Tax\TaxAccess;
use App\Modules\Telephony\Services\FaxAccessService;
use App\Modules\Telephony\Services\TelephonyAccessService;
use App\Shared\Support\RequestSchema;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that is loaded on the first page visit.
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determine the current asset version.
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'auth' => [
                'user' => $request->user()?->load('profile'),
                'abilities' => [
                    'crm_live'=> $request->user()!==null && app(\App\Modules\Intelligence\Services\CrmCalls::class)->enabled() && app(\App\Modules\Sales\Services\SalesAccess::class)->staff($request->user()),
                    'cartable_view' => $request->user()?->hasPermission('cartable.view') ?? false,
                    'tasks_view' => $request->user()?->hasPermission('tasks.view') ?? false,
                    'correspondence_view' => $request->user()?->hasPermission('correspondence.view') ?? false,
                    'correspondence_create' => $request->user()?->hasPermission('correspondence.create') ?? false,
                    'archive_central' => $request->user() !== null && $request->user()->isActive() && app(OrganizationDepartmentRoleService::class)->userBelongsTo($request->user(), OrganizationDepartmentRoleService::CENTRAL_ARCHIVE),
                    'archive_units_manage' => $request->user()?->isActive() && ($request->user()->isSystemAdmin() || $request->user()->managedDepartments()->where('is_active', true)->exists() || DepartmentArchiveSetting::query()->where('archivist_id', $request->user()->id)->whereIn('department_id', $request->user()->departments()->where('departments.is_active', true)->select('departments.id'))->exists()),
                    'documents_view' => $request->user() !== null && app(ArchiveAccessService::class)->canEnter($request->user()),
                    'projects_view' => $request->user()?->hasPermission('projects.view') ?? false,
                    'users_view' => $request->user()?->hasPermission('users.view') ?? false,
                    'departments_view' => $request->user()?->hasPermission('departments.view') ?? false,
                    'roles_view' => $request->user()?->hasPermission('roles.view') ?? false,
                    'external_parties_view' => $request->user()?->hasPermission('external_parties.view') ?? false,
                    'telephony_manage' => config('telephony.enabled', false) && $request->user()?->isActive() && $request->user()->hasPermission('settings.manage'),
                    'telephony_access' => config('telephony.enabled', false) && $request->user() !== null && app(TelephonyAccessService::class)->canEnter($request->user()),
                    'telephony_fax' => config('telephony.enabled', false) && $request->user() !== null && app(FaxAccessService::class)->mayRead($request->user()),
                    'sales_tax' => $request->user() !== null && app(TaxAccess::class)->allowed($request->user(), 'inquire'),
                    'intelligence_access' => $request->user()?->isActive() && RequestSchema::hasTable('intelligence_settings'),
                    'operations_access' => $request->user() !== null && app(OperationsAccess::class)->enter($request->user()),
                    'payroll_access' => $request->user() !== null && app(PayrollAccess::class)->enter($request->user()),
                    'payroll_staff' => $request->user() !== null && app(PayrollAccess::class)->staff($request->user()),
                    'payroll_import_users' => $request->user() !== null && app(PayrollAccess::class)->ready() && app(LegacyPayrollUsers::class)->authorized($request->user()),
                    'payroll_settings' => $request->user() !== null && app(PayrollAccess::class)->ready() && (app(PayrollAccess::class)->configure($request->user()) || app(PayrollAccess::class)->manager($request->user()) || app(PayrollAccess::class)->staff($request->user())),
                    'planning_access' => $request->user()?->isActive() && app(MeetingAccess::class)->ready(),
                    'sales_access' => $request->user() !== null && app(SalesAccess::class)->enter($request->user()),
                    'email_access' => $request->user() !== null && app(EmailAccess::class)->enter($request->user()),
                    'settings_manage' => $request->user()?->hasPermission('settings.manage') ?? false,
                    'departments_create' => $request->user()?->hasPermission('departments.create') ?? false,
                    'departments_edit' => $request->user()?->hasPermission('departments.edit') ?? false,
                    'departments_delete' => $request->user()?->hasPermission('departments.delete') ?? false,
                    'departments_toggle_status' => $request->user()?->hasPermission('departments.toggle_status') ?? false,
                    'departments_manage_positions' => $request->user()?->hasPermission('departments.manage_positions') ?? false,
                    'users_manage_departments' => $request->user()?->hasPermission('users.manage_departments') ?? false,
                    'users_manage_roles' => $request->user()?->hasPermission('users.manage_roles') ?? false,
                    'custom_fields_manage' => $request->user()?->hasPermission('custom_fields.manage') ?? false,
                ],
            ],
        ];
    }

    protected function reflash(Request $request): void
    {
        if ($request->user() && $request->hasSession() && ! $request->isMethodSafe()) {
            $session = $request->session();
            if (! $session->hasAny(['errors', 'error', 'warning'])) {
                $message = $session->get('success');
                $action = $request->route()?->getActionMethod() ?? '';
                if (! filled($message) && preg_match('/^(store|update|save)([A-Z]|$)/', $action)) {
                    $message = 'تغییرات ذخیره شد.';
                }
                if (is_string($message) && filled($message)) {
                    Inertia::flash('saveSuccess', $message);
                }
            }
        }

        parent::reflash($request);
    }
}
