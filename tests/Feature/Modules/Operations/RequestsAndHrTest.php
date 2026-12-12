<?php

namespace Tests\Feature\Modules\Operations;

use App\Core\Departments\Models\Department;
use App\Core\Permissions\Models\Permission;
use App\Core\Roles\Models\Role;
use App\Models\User;
use App\Modules\Cartable\Services\CartableService;
use App\Modules\Documents\Models\Document;
use App\Modules\Operations\Models\BusinessRequest;
use App\Modules\Operations\Models\EmployeeHistory;
use App\Modules\Operations\Models\InventoryItem;
use App\Modules\Operations\Models\LeaveAccount;
use App\Modules\Operations\Models\LeavePolicy;
use App\Modules\Operations\Models\OperationsNotice;
use App\Modules\Operations\Models\OperationsSetting;
use App\Modules\Operations\Models\Warehouse;
use App\Modules\Operations\Services\HrService;
use App\Modules\Operations\Services\InventoryService;
use App\Modules\Operations\Services\LeaveService;
use App\Modules\Operations\Services\OperationsAccess;
use App\Modules\Operations\Services\OperationsNotices;
use App\Modules\Operations\Services\RequestService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class RequestsAndHrTest extends TestCase
{
    use RefreshDatabase;

    private User $employee;

    private User $manager;

    private User $hr;

    private User $other;

    private Department $unit;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->employee = User::factory()->create(['status' => 'active']);
        $this->manager = User::factory()->create(['status' => 'active']);
        $this->hr = User::factory()->create(['status' => 'active']);
        $this->other = User::factory()->create(['status' => 'active']);
        $this->unit = Department::create(['name' => 'Operations', 'manager_id' => $this->manager->id, 'is_active' => true]);
        $hr = Department::create(['name' => 'HR', 'manager_id' => $this->hr->id, 'is_active' => true]);
        $this->employee->departments()->attach($this->unit->id);
        $s = OperationsSetting::findOrFail(1);
        $c = $s->configuration;
        $c['hr'] = ['department_id' => $hr->id, 'delegates' => []];
        $policy = [['type' => 'department', 'id' => $this->unit->id], ['type' => 'department', 'id' => $hr->id]];
        $c['approval_policies'] = ['personnel' => $policy, 'leave' => $policy];
        $s->update(['configuration' => $c]);
    }

    private function request(string $kind = 'personnel', array $payload = []): BusinessRequest
    {
        $base = $kind === 'personnel' ? ['subject' => 'employment_letter', 'description' => 'Private sensitive note'] : $payload;

        return app(RequestService::class)->save($this->employee, ['kind' => $kind, 'title' => 'Request', 'department_id' => $this->unit->id, 'payload' => $base]);
    }

    public function test_private_payload_two_step_approval_and_revision_guards(): void
    {
        $r = $this->request();
        $a = app(OperationsAccess::class);
        $service = app(RequestService::class);
        $this->assertFalse($a->view($this->other, $r));
        $this->assertTrue($a->view($this->employee, $r));
        $this->assertStringNotContainsString('Private sensitive note', DB::table('operations_requests')->value('payload'));
        $service->submit($this->employee, $r, 1);
        $r->refresh();
        $this->assertSame('submitted', $r->status);
        $this->assertStringNotContainsString($r->title, json_encode(OperationsNotice::firstOrFail()->payload));
        $this->assertTrue($a->pending($this->manager)->whereKey($r->id)->exists());
        $this->assertFalse($a->pending($this->hr)->whereKey($r->id)->exists());
        $service->decide($this->manager, $r, 2, 'approve', null);
        $r->refresh();
        $this->assertSame('submitted', $r->status);
        $service->decide($this->hr, $r, 3, 'approve', null);
        $r->refresh();
        $this->assertSame('approved', $r->status);
        $this->assertSame(2, $r->events()->whereIn('action', ['approved', 'approved_step'])->count());
    }

    public function test_manager_replacement_revokes_unacted_approval_access(): void
    {
        $r = $this->request();
        app(RequestService::class)->submit($this->employee, $r, 1);
        $this->unit->update(['manager_id' => $this->other->id]);
        $a = app(OperationsAccess::class);
        $this->assertFalse($a->view($this->manager, $r));
        $this->assertTrue($a->pending($this->other)->whereKey($r->id)->exists());
        app(RequestService::class)->decide($this->other, $r->fresh(), 2, 'approve', null);
        $this->assertSame(1, $r->fresh()->approval_step);
    }

    public function test_returned_edit_starts_new_access_generation_and_keeps_old_events(): void
    {
        $r = $this->request();
        $s = app(RequestService::class);
        $s->submit($this->employee, $r, 1);
        $s->decide($this->manager, $r->fresh(), 2, 'return', 'Complete this');
        $this->unit->update(['manager_id' => $this->other->id]);
        $s->save($this->employee, ['revision' => 3, 'kind' => 'personnel', 'title' => 'Changed', 'department_id' => $this->unit->id, 'payload' => ['subject' => 'employment_letter', 'description' => 'New private text']], $r->fresh());
        $this->assertFalse(app(OperationsAccess::class)->view($this->manager, $r->fresh()));
        $this->assertSame(1, $r->events()->where('action', 'returned')->count());
    }

    public function test_leave_reserves_consumes_and_reverses_without_double_charge(): void
    {
        $p = LeavePolicy::create(['name' => 'Configured leave', 'deducts_balance' => true, 'day_minutes' => 480, 'is_active' => true]);
        $ls = app(LeaveService::class);
        $ls->adjust($this->hr, $this->employee, $p->id, 600, 'Opening balance', (string) Str::uuid());
        $start = now('Asia/Tehran')->addDay()->setTime(9, 0);
        $r = $this->request('leave', ['policy_id' => $p->id, 'starts_at' => $start->format('Y-m-d\TH:i:s'), 'ends_at' => $start->copy()->addHours(2)->format('Y-m-d\TH:i:s'), 'requested_minutes' => 120, 'reason' => 'Personal']);
        $s = app(RequestService::class);
        $s->submit($this->employee, $r, 1);
        $a = LeaveAccount::firstOrFail();
        $this->assertSame(600, $a->balance_minutes);
        $this->assertSame(120, $a->reserved_minutes);
        $s->decide($this->manager, $r->fresh(), 2, 'approve', null);
        $s->decide($this->hr, $r->fresh(), 3, 'approve', null);
        $this->assertSame(480, $a->fresh()->balance_minutes);
        $this->assertSame(0, $a->fresh()->reserved_minutes);
        $ls->revokeApproved($this->hr, $r->fresh(), 4, 'Cancelled by HR');
        $this->assertSame(600, $a->fresh()->balance_minutes);
        $this->assertSame('cancelled', $r->fresh()->status);
        $this->assertSame(3, DB::table('hr_leave_entries')->count());
    }

    public function test_leave_withdrawal_releases_hold_and_adjustment_is_idempotent(): void
    {
        $p = LeavePolicy::create(['name' => 'Leave', 'deducts_balance' => true, 'day_minutes' => 480, 'is_active' => true]);
        $key = (string) Str::uuid();
        $ls = app(LeaveService::class);
        $ls->adjust($this->hr, $this->employee, $p->id, 300, 'Balance', $key);
        $ls->adjust($this->hr, $this->employee, $p->id, 300, 'Balance', $key);
        $this->assertSame(300, LeaveAccount::first()->balance_minutes);
        $start = now('Asia/Tehran')->addDays(2)->setTime(9, 0);
        $r = $this->request('leave', ['policy_id' => $p->id, 'starts_at' => $start->format('Y-m-d\TH:i:s'), 'ends_at' => $start->copy()->addHour()->format('Y-m-d\TH:i:s'), 'requested_minutes' => 60]);
        $s = app(RequestService::class);
        $s->submit($this->employee, $r, 1);
        $s->withdraw($this->employee, $r->fresh(), 2, 'Not needed');
        $a = LeaveAccount::first();
        $this->assertSame(0, $a->reserved_minutes);
        $this->assertSame(300, $a->balance_minutes);
    }

    public function test_attendance_in_and_out_are_idempotent_and_private_fields_are_encrypted(): void
    {
        $h = app(HrService::class);
        $in = (string) Str::uuid();
        $out = (string) Str::uuid();
        $row = $h->punch($this->employee, false, $in);
        $this->assertSame($row->id, $h->punch($this->employee, false, $in)->id);
        $h->punch($this->employee, true, $out);
        $this->assertSame($row->id, $h->punch($this->employee, true, $out)->id);
        $this->assertSame(1, DB::table('hr_attendance')->count());
        $this->assertSame(2, DB::table('hr_attendance_receipts')->count());
        $record = $h->save($this->hr, $this->employee, ['revision' => 1, 'personnel_code' => 'EMP-1', 'employment_type' => 'fixed_term', 'employment_status' => 'active', 'private_data' => ['national_id' => '1234567890', 'notes' => 'Private employee data']]);
        $this->assertStringNotContainsString('1234567890', DB::table('hr_employee_records')->value('private_data'));
        $this->assertArrayNotHasKey('private_data', $record->toArray());
        $this->assertTrue($h->view($this->employee, $record));
        $this->assertFalse($h->view($this->other, $record));
    }

    public function test_outbox_skips_revoked_recipient_and_is_idempotent(): void
    {
        $r = $this->request();
        app(RequestService::class)->submit($this->employee, $r, 1);
        $pending = OperationsNotice::create(['request_id' => $r->id, 'recipient_id' => $this->manager->id, 'delivery_key' => str_repeat('f', 64), 'payload' => ['type' => 'operations_request', 'title' => 'Pending notice', 'message' => 'Synthetic only', 'url' => '/operations/requests/'.$r->id], 'status' => 'pending', 'created_at' => now()]);
        $this->unit->update(['manager_id' => $this->other->id]);
        $this->assertSame(0, app(OperationsNotices::class)->dispatch());
        $this->assertSame(0, app(OperationsNotices::class)->dispatch());
        $this->assertSame('skipped', $pending->fresh()->status);
    }

    public function test_http_private_pages_search_and_cartable_follow_current_scope(): void
    {
        $r = $this->request();
        $this->actingAs($this->employee)->get(route('operations.requests.show', $r))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('Operations/Requests/Show')->where('payload.description', 'Private sensitive note')->missing('record.payload'));
        $this->get(route('operations.requests.create'))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('Operations/Requests/Form')->has('departments', 1));
        $this->actingAs($this->other)->get(route('operations.requests.show', $r))->assertNotFound();
        $this->get(route('planning.search', ['q' => 'Request']))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->has('groups.requests', 0));
        app(RequestService::class)->submit($this->employee, $r, 1);
        $this->assertCount(1, app(CartableService::class)->for($this->manager)['operationsApprovals']);
        $this->assertCount(0, app(CartableService::class)->for($this->other)['operationsApprovals']);
        $this->actingAs($this->manager)->get(route('planning.search', ['q' => 'Request']))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->has('groups.requests', 1));
    }

    public function test_private_documents_do_not_inherit_generic_creator_or_granted_access(): void
    {
        Storage::fake('local');
        $r = $this->request();
        $this->actingAs($this->employee)->post(route('operations.requests.documents', $r), ['revision' => '1', 'title' => 'Private attachment', 'file' => UploadedFile::fake()->createWithContent('note.txt', 'Confidential test fixture')])->assertSessionHasNoErrors()->assertRedirect();
        $document = Document::latest('id')->firstOrFail();
        $this->assertSame(2, $r->fresh()->revision);
        $this->get(route('documents.download', $document))->assertOk();
        $this->actingAs($this->other)->get(route('documents.download', $document))->assertForbidden();
        $document->accesses()->create(['user_id' => $this->other->id, 'access_level' => 'view', 'granted_by' => $this->employee->id]);
        $this->assertFalse(Gate::forUser($this->other)->allows('view', $document));
        $this->assertFalse(Gate::forUser($this->employee)->allows('delete', $document));
        app(RequestService::class)->submit($this->employee, $r->fresh(), 2);
        $this->actingAs($this->employee)->post(route('operations.requests.documents', $r), ['revision' => 3, 'title' => 'Too late', 'file' => UploadedFile::fake()->createWithContent('late.txt', 'test')])->assertForbidden();
    }

    public function test_hr_http_pages_enforce_private_records_and_department_manager_delegate_scope(): void
    {
        app(HrService::class)->save($this->hr, $this->employee, ['revision' => 1, 'personnel_code' => 'EMP-HTTP', 'employment_type' => 'fixed_term', 'employment_status' => 'active', 'private_data' => ['notes' => 'Private record']]);
        $this->actingAs($this->employee)->get(route('operations.hr.me'))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('Operations/Hr/Employee')->where('privateData.notes', 'Private record')->where('canManage', false));
        $this->actingAs($this->other)->get(route('operations.hr.employee', $this->employee))->assertNotFound();
        $this->get(route('operations.hr.index'))->assertForbidden();
        $this->get(route('operations.delegates', 'hr'))->assertForbidden();
        $this->actingAs($this->hr)->get(route('operations.delegates', 'hr'))->assertOk();
        $this->get(route('operations.hr.index'))->assertOk();
        $this->get(route('operations.hr.policies'))->assertOk();
        $this->put(route('operations.delegates.save', 'hr'), ['revision' => '1', 'delegates' => [$this->other->id]])->assertSessionHasErrors('delegates');
    }

    public function test_invalid_internal_decision_cannot_silently_reject_request(): void
    {
        $r = $this->request();
        app(RequestService::class)->submit($this->employee, $r, 1);
        try {
            app(RequestService::class)->decide($this->manager, $r->fresh(), 2, 'invalid', null);
            $this->fail('Invalid decision accepted');
        } catch (HttpException $e) {
            $this->assertSame(422, $e->getStatusCode());
        }
        $this->assertSame('submitted', $r->fresh()->status);
    }

    public function test_operations_pages_render_synthetic_browser_fixtures(): void
    {
        $dir = getenv('OFFICE_OPERATIONS_UI_DIR');
        $origin = getenv('OFFICE_OPERATIONS_UI_ORIGIN');
        if ($origin) {
            URL::forceRootUrl($origin);
        }
        $this->employee->update(['name' => 'مریم احمدی']);
        $this->hr->update(['name' => 'علی رضایی']);
        $request = $this->request();
        $policy = LeavePolicy::create(['name' => 'مرخصی استحقاقی سازمان', 'deducts_balance' => true, 'day_minutes' => 480, 'is_active' => true]);
        app(LeaveService::class)->adjust($this->hr, $this->employee, $policy->id, 960, 'ماندهٔ افتتاحیهٔ آزمایشی', (string) Str::uuid());
        app(HrService::class)->save($this->hr, $this->employee, ['revision' => 1, 'personnel_code' => 'TEST-01', 'employment_type' => 'fixed_term', 'employment_status' => 'active', 'private_data' => ['notes' => 'اطلاعات ساختگی برای بررسی رابط کاربری']]);
        $this->actingAs($this->employee);
        foreach (['operations-index' => route('operations.index'), 'operations-requests' => route('operations.requests.index'), 'operations-request-form' => route('operations.requests.create'), 'operations-request' => route('operations.requests.show', $request), 'operations-employee' => route('operations.hr.me'), 'operations-ledger' => route('operations.hr.ledger', $this->employee), 'operations-history' => route('operations.hr.history', $this->employee)] as $name => $url) {
            $response = $this->get($url)->assertOk();
            if ($dir) {
                file_put_contents($dir.'/'.$name.'.html', $response->getContent());
            }
        }
        $permission = Permission::firstOrCreate(['code' => 'settings.manage'], ['name' => 'Settings', 'module' => 'settings']);
        $role = Role::create(['code' => 'OPS_UI', 'name' => 'Fixture role', 'is_active' => true]);
        $role->permissions()->attach($permission->id, ['scope' => 'organization']);
        $this->hr->roles()->attach($role->id);
        $s = OperationsSetting::find(1);
        $c = $s->configuration;
        $c['inventory'] = $c['hr'];
        $s->update(['configuration' => $c]);
        $warehouse = Warehouse::create(['code' => 'UI-MAIN', 'name' => 'انبار مرکزی سازمان', 'department_id' => $c['hr']['department_id']]);
        $item = InventoryItem::create(['code' => 'UI-ITEM', 'name' => 'کاغذ تحریر اندازهٔ A4 برای واحدهای سازمان', 'unit' => 'بسته', 'minimum_milli' => 10000]);
        app(InventoryService::class)->post($this->hr, ['request_key' => (string) Str::uuid(), 'kind' => 'receipt', 'warehouse_id' => $warehouse->id, 'items' => [['item_id' => $item->id, 'quantity' => '5.250']], 'reason' => 'رسید آزمایشی برای بررسی رابط']);
        $this->actingAs($this->hr->fresh());
        foreach (['operations-settings' => route('operations.settings'), 'operations-delegates' => route('operations.delegates', 'hr'), 'operations-people' => route('operations.hr.index'), 'operations-policies' => route('operations.hr.policies'), 'operations-employee-manage' => route('operations.hr.employee', $this->employee), 'operations-inventory' => route('operations.inventory.index'), 'operations-masters' => route('operations.inventory.masters'), 'operations-movements' => route('operations.inventory.movements')] as $name => $url) {
            $response = $this->get($url)->assertOk();
            if ($dir) {
                file_put_contents($dir.'/'.$name.'.html', $response->getContent());
            }
        }
    }

    public function test_employment_history_keeps_encrypted_prior_versions_and_source_acl(): void
    {
        $service = app(HrService::class);
        $v = ['revision' => 1, 'personnel_code' => 'HISTORY-01', 'employment_type' => 'fixed_term', 'employment_status' => 'active', 'private_data' => ['notes' => 'Original private note']];
        $record = $service->save($this->hr, $this->employee, $v);
        $v['revision'] = $record->revision;
        $v['employment_status'] = 'terminated';
        $v['private_data']['notes'] = 'New private note';
        $service->save($this->hr, $this->employee, $v);
        $entries = EmployeeHistory::orderBy('revision')->get();
        $this->assertSame(2, $entries->count());
        $this->assertSame('Original private note', $entries[0]->snapshot['private_data']['notes']);
        $this->assertStringNotContainsString('Original private note', DB::table('hr_employee_history')->orderBy('id')->value('snapshot'));
        $this->actingAs($this->other)->get(route('operations.hr.history', $this->employee))->assertNotFound();
        $this->actingAs($this->employee)->get(route('operations.hr.history', $this->employee))->assertOk();
    }

    public function test_settings_http_accepts_requester_manager_step_without_an_id(): void
    {
        $permission = Permission::firstOrCreate(['code' => 'settings.manage'], ['name' => 'Settings', 'module' => 'settings']);
        $role = Role::create(['code' => 'OPS_SETTINGS', 'name' => 'Settings fixture', 'is_active' => true]);
        $role->permissions()->attach($permission->id, ['scope' => 'organization']);
        $this->other->roles()->attach($role->id);
        $setting = OperationsSetting::find(1);
        $config = $setting->configuration;
        $config['approval_policies']['personnel'] = [['type' => 'requester_manager', 'id' => null], ['type' => 'user', 'id' => $this->hr->id]];
        $this->actingAs($this->other->fresh())->put(route('operations.settings.save'), array_merge($config, ['revision' => '1']))->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame(2, $setting->fresh()->revision);
        $this->assertFalse(app(OperationsAccess::class)->staff($this->other, 'hr'));
    }

    public function test_personnel_fulfillment_is_separate_from_approval_and_revision_guarded(): void
    {
        $r = $this->request();
        $s = app(RequestService::class);
        $s->submit($this->employee, $r, 1);
        $s->decide($this->manager, $r->fresh(), 2, 'approve', null);
        $s->decide($this->hr, $r->fresh(), 3, 'approve', null);
        $this->assertSame('approved', $r->fresh()->status);
        $this->actingAs($this->other)->post(route('operations.requests.fulfill-personnel', $r), ['revision' => 4, 'reason' => 'No permission'])->assertForbidden();
        $this->actingAs($this->hr)->post(route('operations.requests.fulfill-personnel', $r), ['revision' => 4, 'reason' => 'Employment letter delivered'])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame('fulfilled', $r->fresh()->status);
        $this->assertSame(1, $r->events()->where('action', 'fulfilled')->count());
        $this->post(route('operations.requests.fulfill-personnel', $r), ['revision' => 4, 'reason' => 'Repeated'])->assertStatus(409);
    }
}
