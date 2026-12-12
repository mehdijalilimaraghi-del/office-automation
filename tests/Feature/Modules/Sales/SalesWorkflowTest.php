<?php

namespace Tests\Feature\Modules\Sales;

use App\Core\Departments\Models\Department;
use App\Core\ExternalParties\Models\ExternalOrganization;
use App\Core\Permissions\Models\Permission;
use App\Core\Roles\Models\Role;
use App\Models\User;
use App\Modules\Cartable\Services\CartableService;
use App\Modules\Notifications\Notifications\ReminderNotification;
use App\Modules\Sales\Models\Activity;
use App\Modules\Sales\Models\CatalogItem;
use App\Modules\Sales\Models\Customer;
use App\Modules\Sales\Models\SalesDocument;
use App\Modules\Sales\Models\SalesSetting;
use App\Modules\Sales\Services\SalesAccess;
use App\Modules\Sales\Services\SalesCalculator;
use App\Modules\Sales\Services\SalesDocumentService;
use App\Modules\Tasks\Models\Task;
use App\Modules\Tasks\Services\TaskReminderDispatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class SalesWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private User $staff;

    private User $finance;

    private User $director;

    private Department $unit;

    private Department $financeUnit;

    private Department $directorUnit;

    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->staff = User::factory()->create(['status' => 'active']);
        $this->finance = User::factory()->create(['status' => 'active']);
        $this->director = User::factory()->create(['status' => 'active']);
        $this->unit = Department::create(['name' => 'Sales', 'manager_id' => $this->staff->id, 'is_active' => true]);
        $this->financeUnit = Department::create(['name' => 'Finance', 'manager_id' => $this->finance->id, 'is_active' => true]);
        $this->directorUnit = Department::create(['name' => 'Director', 'manager_id' => $this->director->id, 'is_active' => true]);
        $s = SalesSetting::findOrFail(1);
        $c = $s->configuration;
        $c['department_id'] = $this->unit->id;
        $c['approvals'] = ['quotation' => ['mode' => 'one', 'user_id' => $this->finance->id], 'invoice' => ['mode' => 'two', 'department_ids' => [$this->financeUnit->id, $this->directorUnit->id]]];
        $s->update(['configuration' => $c]);
        $org = ExternalOrganization::create(['name' => 'Refinery', 'status' => 'active']);
        $this->customer = Customer::create(['department_id' => $this->unit->id, 'external_organization_id' => $org->id, 'owner_id' => $this->staff->id, 'name' => $org->name, 'is_active' => true]);
    }

    private function data(string $kind = 'quotation'): array
    {
        return ['kind' => $kind, 'customer_id' => $this->customer->id, 'subject' => 'Supply and installation', 'revision' => 1, 'terms' => 'Delivery after approval', 'lines' => [['catalog_item_id' => null, 'kind' => 'goods', 'description' => 'Pump', 'unit' => 'piece', 'quantity' => '2.500', 'unit_price' => '1200', 'discount_bps' => 1000, 'tax_bps' => 900], ['kind' => 'service', 'description' => 'Installation', 'unit' => 'hour', 'quantity' => '1', 'unit_price' => '1000', 'discount_bps' => 0, 'tax_bps' => 0]]];
    }

    private function make(string $kind = 'quotation'): SalesDocument
    {
        return app(SalesDocumentService::class)->save($this->data($kind), $this->staff);
    }

    public function test_totals_and_exact_rial_conversion(): void
    {
        $d = $this->make();
        $this->assertSame(4000, $d->subtotal_rial);
        $this->assertSame(300, $d->discount_rial);
        $this->assertSame(243, $d->tax_rial);
        $this->assertSame(3943, $d->total_rial);
        $this->assertSame(1, app(SalesCalculator::class)->money('0.1', 'IRT'));
        $this->assertSame('3943', $d->toArray()['total_rial']);
    }

    public function test_two_stage_invoice_cannot_skip_and_settings_do_not_rewrite_policy(): void
    {
        $s = app(SalesDocumentService::class);
        $d = $s->submit($this->make('invoice'), $this->staff, 1);
        $this->assertSame($this->financeUnit->id, $d->approval_department_id);
        $this->actingAs($this->director)->post(route('sales.documents.decide', $d), ['revision' => 2, 'decision' => 'approve'])->assertForbidden();
        $row = SalesSetting::find(1);
        $c = $row->configuration;
        $c['approvals']['invoice'] = ['mode' => 'one', 'user_id' => $this->staff->id];
        $row->update(['configuration' => $c]);
        $d = $s->decide($d, $this->finance, 2, 'approve', 'Reviewed');
        $this->assertSame('submitted', $d->status);
        $this->assertSame($this->directorUnit->id, $d->approval_department_id);
        $d = $s->decide($d, $this->director, 3, 'approve', null);
        $this->assertSame('approved', $d->status);
        $this->assertCount(2, $d->approval_policy);
        $this->assertSame(2, $d->events()->where('action', 'approved_step')->count());
    }

    public function test_outsiders_cannot_read_or_submit(): void
    {
        $d = $this->make();
        $u = User::factory()->create(['status' => 'active']);
        $this->assertFalse(app(SalesAccess::class)->enter($u));
        $this->actingAs($u)->get(route('sales.customers.show', $this->customer))->assertForbidden();
        $this->actingAs($u)->post(route('sales.documents.submit', $d), ['revision' => 1])->assertForbidden();
        $this->assertSame('draft', $d->fresh()->status);
    }

    public function test_returns_need_note_and_changes_need_fresh_approval(): void
    {
        $s = app(SalesDocumentService::class);
        $d = $s->submit($this->make(), $this->staff, 1);
        $this->actingAs($this->finance)->post(route('sales.documents.decide', $d), ['revision' => 2, 'decision' => 'return'])->assertSessionHasErrors('note');
        $d = $s->decide($d, $this->finance, 2, 'return', 'Correct price');
        $data = $this->data();
        $data['revision'] = $d->revision;
        $data['lines'][0]['unit_price'] = '2000';
        $d = $s->save($data, $this->staff, $d);
        $this->assertSame('draft', $d->status);
        $this->assertNull($d->approval_policy);
        $this->assertNull($d->approved_at);
        $this->assertGreaterThan(3943, $d->total_rial);
    }

    public function test_approved_content_and_stale_revisions_are_protected(): void
    {
        $s = app(SalesDocumentService::class);
        $d = $s->submit($this->make(), $this->staff, 1);
        $this->actingAs($this->finance)->post(route('sales.documents.decide', $d), ['revision' => 1, 'decision' => 'approve'])->assertStatus(409);
        $d = $s->decide($d, $this->finance, 2, 'approve', null);
        $data = $this->data();
        $data['revision'] = 3;
        $this->actingAs($this->staff)->put(route('sales.documents.update', $d), $data)->assertStatus(409);
        $this->assertSame(3943, $d->fresh()->total_rial);
    }

    public function test_catalog_price_cannot_be_forged(): void
    {
        $item = CatalogItem::create(['code' => 'P1', 'name' => 'Pump', 'kind' => 'goods', 'unit' => 'piece', 'price_rial' => 5000, 'is_active' => true]);
        $row = SalesSetting::find(1);
        $c = $row->configuration;
        $c['pricing_mode'] = 'catalog';
        $row->update(['configuration' => $c]);
        $data = $this->data();
        $data['lines'] = [array_merge($data['lines'][0], ['catalog_item_id' => $item->id, 'unit_price' => '1', 'quantity' => '1', 'discount_bps' => 0, 'tax_bps' => 0])];
        $d = app(SalesDocumentService::class)->save($data, $this->staff);
        $this->assertSame(5000, $d->total_rial);
        $this->expectException(ValidationException::class);
        $this->make();
    }

    public function test_delegate_membership_revocation(): void
    {
        $u = User::factory()->create(['status' => 'active']);
        $this->unit->members()->attach($u->id, ['is_primary' => false]);
        $row = SalesSetting::find(1);
        $c = $row->configuration;
        $c['delegates'] = [$u->id];
        $row->update(['configuration' => $c]);
        $this->assertTrue(app(SalesAccess::class)->staff($u));
        $this->unit->members()->detach($u->id);
        $this->assertFalse(app(SalesAccess::class)->staff($u));
    }

    public function test_accepted_quotation_converts_once_and_invoice_needs_new_approval(): void
    {
        $s = app(SalesDocumentService::class);
        $d = $s->submit($this->make(), $this->staff, 1);
        $d = $s->decide($d, $this->finance, 2, 'approve', null);
        $this->actingAs($this->staff)->post(route('sales.documents.accept', $d), ['revision' => 3, 'note' => 'Customer email acceptance'])->assertRedirect();
        $d->refresh();
        $order = $s->convert($d, $this->staff, 4, 'order');
        $invoice = $s->convert($order, $this->staff, 1, 'invoice');
        $this->assertSame(3943, $invoice->total_rial);
        $this->assertSame('draft', $invoice->status);
        $this->assertNull($invoice->approval_policy);
        $this->assertSame($order->id, $invoice->source_id);
        $this->expectException(ValidationException::class);
        $s->convert($d, $this->staff, 4, 'order');
    }

    public function test_quantity_bounds_prevent_overflow(): void
    {
        $this->expectException(ValidationException::class);
        app(SalesCalculator::class)->calculate([['quantity' => '1001', 'unit_price' => '100000000000', 'discount_bps' => 0, 'tax_bps' => 0]], 'IRR', 'half_up');
    }

    private function admin(): User
    {
        $u = User::factory()->create(['status' => 'active']);
        $p = Permission::firstOrCreate(['code' => 'settings.manage'], ['name' => 'Settings']);
        $role = Role::create(['name' => 'Sales settings administrator', 'code' => 'SALES_ADMIN_TEST', 'is_active' => true]);
        $role->permissions()->attach($p->id, ['scope' => 'organization']);
        $u->roles()->attach($role);

        return $u;
    }

    public function test_settings_are_configurable_and_protected_against_stale_saves(): void
    {
        $u = $this->admin();
        $s = SalesSetting::find(1);
        $data = $s->configuration + ['revision' => 1];
        $data['currency'] = 'IRT';
        $data['rounding'] = 'floor';
        $this->actingAs($u)->put(route('sales.settings.save'), $data)->assertSessionHasNoErrors();
        $this->assertSame('IRT', $s->fresh()->configuration['currency']);
        $this->assertSame(2, $s->fresh()->revision);
        $this->put(route('sales.settings.save'), $data)->assertStatus(409);
        $this->actingAs($this->staff)->put(route('sales.settings.save'), $data)->assertForbidden();
    }

    public function test_invalid_delegates_and_duplicate_managers_are_rejected(): void
    {
        $u = $this->admin();
        $data = SalesSetting::find(1)->configuration + ['revision' => 1];
        $data['delegates'] = [$this->director->id];
        $this->actingAs($u)->put(route('sales.settings.save'), $data)->assertSessionHasErrors('delegates');
        $data['delegates'] = [];
        $this->directorUnit->update(['manager_id' => $this->finance->id]);
        $this->put(route('sales.settings.save'), $data)->assertSessionHasErrors('approvals.invoice');
        $this->assertSame(1, SalesSetting::find(1)->revision);
    }

    public function test_cartable_receives_only_assigned_sales_approvals(): void
    {
        $s = app(SalesDocumentService::class);
        $d = $s->submit($this->make('invoice'), $this->staff, 1);
        $finance = app(CartableService::class)->for($this->finance);
        $director = app(CartableService::class)->for($this->director);
        $this->assertCount(1, $finance['salesApprovals']);
        $this->assertCount(0, $director['salesApprovals']);
        $this->assertSame($d->id, $finance['salesApprovals'][0]['id']);
    }

    public function test_follow_up_reuses_task_scope_reminders_and_recipient_can_open_it(): void
    {
        $delegate = User::factory()->create(['status' => 'active']);
        $delegate->departments()->attach($this->unit->id, ['is_primary' => false]);
        $setting = SalesSetting::find(1);
        $config = $setting->configuration;
        $config['delegates'] = [$delegate->id];
        $setting->update(['configuration' => $config]);
        $this->assertFalse($delegate->hasPermission('tasks.view'));
        $this->assertFalse($delegate->hasPermission('tasks.create'));
        $this->actingAs($delegate)->post(route('sales.activities.store', $this->customer), ['kind' => 'call', 'title' => 'Follow contract', 'note' => 'Call customer', 'next_at' => now()->addMinute()->toDateTimeString(), 'assignee_id' => $delegate->id])->assertSessionHasNoErrors();
        $activity = Activity::where('title', 'Follow contract')->firstOrFail();
        $task = Task::findOrFail($activity->task_id);
        $this->assertSame($this->unit->id, (int) $task->department_id);
        $this->assertTrue($delegate->hasPermission('tasks.view'));
        $this->assertFalse($delegate->hasPermission('tasks.create'));
        $this->get(route('tasks.show', $task))->assertOk();
        $this->travel(2)->minutes();
        $dispatcher = app(TaskReminderDispatcher::class);
        $this->assertSame(1, $dispatcher->dispatch());
        $this->assertSame(0, $dispatcher->dispatch());
        Notification::assertSentTo($delegate, ReminderNotification::class, fn ($notification) => str_contains($notification->toDatabase($delegate)['url'], '/tasks/'.$task->id));
        $this->actingAs($this->staff)->get(route('tasks.show', $task))->assertOk();
    }

    public function test_another_delegate_does_not_gain_access_to_follow_up_task(): void
    {
        $a = User::factory()->create(['status' => 'active']);
        $b = User::factory()->create(['status' => 'active']);
        foreach ([$a, $b] as $u) {
            $u->departments()->attach($this->unit->id, ['is_primary' => false]);
        }$setting = SalesSetting::find(1);
        $config = $setting->configuration;
        $config['delegates'] = [$a->id, $b->id];
        $setting->update(['configuration' => $config]);
        $this->actingAs($a)->post(route('sales.activities.store', $this->customer), ['kind' => 'call', 'title' => 'Private assigned task', 'next_at' => now()->addMinute()->toDateTimeString(), 'assignee_id' => $a->id])->assertSessionHasNoErrors();
        $task = Task::where('title', 'Private assigned task')->firstOrFail();
        $this->actingAs($b)->get(route('tasks.show', $task))->assertForbidden();
        $this->get(route('sales.customers.show', $this->customer))->assertOk()->assertInertia(fn ($page) => $page->where('activities.data.0.task', null));
    }

    public function test_notification_can_focus_a_follow_up_beyond_first_history_page(): void
    {
        $first = $this->customer->activities()->create(['created_by' => $this->staff->id, 'kind' => 'note', 'title' => 'Old follow-up', 'next_at' => now()->addMinute()]);
        for ($i = 0; $i < 17; $i++) {
            $this->customer->activities()->create(['created_by' => $this->staff->id, 'kind' => 'note', 'title' => 'Newer note '.$i]);
        }
        $this->actingAs($this->staff)->get(route('sales.customers.show', ['customer' => $this->customer->id, 'activity' => $first->id]))->assertOk()->assertInertia(fn ($page) => $page->where('activities.current_page', 2)->has('activities.data', 3));
    }

    public function test_ui_routes_and_optional_synthetic_captures(): void
    {
        if (getenv('OFFICE_SALES_UI_ORIGIN')) {
            URL::forceRootUrl(getenv('OFFICE_SALES_UI_ORIGIN'));
        }
        CatalogItem::create(['code' => 'PUMP', 'name' => 'پمپ صنعتی', 'kind' => 'goods', 'unit' => 'عدد', 'price_rial' => 120000, 'is_active' => true]);
        CatalogItem::create(['code' => 'INSTALL', 'name' => 'نصب و راه‌اندازی', 'kind' => 'service', 'unit' => 'ساعت', 'price_rial' => 30000, 'is_active' => true]);
        $d = $this->make('invoice');
        $admin = $this->admin();
        $pages = [['index', 'sales.index', [], $this->staff, 'Sales/Index'], ['customers', 'sales.customers.index', [], $this->staff, 'Sales/Customers'], ['customer-form', 'sales.customers.create', [], $this->staff, 'Sales/CustomerForm'], ['customer', 'sales.customers.show', [$this->customer->id], $this->staff, 'Sales/CustomerShow'], ['catalog', 'sales.catalog', [], $this->staff, 'Sales/Catalog'], ['documents', 'sales.documents.index', ['kind' => 'invoice'], $this->staff, 'Sales/Documents'], ['document-form', 'sales.documents.create', ['kind' => 'invoice'], $this->staff, 'Sales/DocumentForm'], ['document', 'sales.documents.show', [$d->id], $this->staff, 'Sales/DocumentShow'], ['settings', 'sales.settings', [], $admin, 'Sales/Settings']];
        foreach ($pages as [$name,$route,$params,$user,$component]) {
            $response = $this->actingAs($user)->get(route($route, $params));
            $response->assertOk()->assertInertia(fn ($page) => $page->component($component));
            if ($dir = getenv('OFFICE_SALES_UI_DIR')) {
                if (! is_dir($dir)) {
                    mkdir($dir, 0700, true);
                }file_put_contents($dir.'/'.$name.'.html', $response->getContent());
            }
        }
    }

    public function test_approver_can_review_current_cycle_after_deciding_but_not_new_content(): void
    {
        $service = app(SalesDocumentService::class);
        $first = $service->submit($this->make(), $this->staff, 1);
        $service->decide($first, $this->finance, 2, 'approve', null);
        $this->actingAs($this->finance)->get(route('sales.documents.show', $first))->assertOk();
        $other = $service->submit($this->make(), $this->staff, 1);
        $other = $service->decide($other, $this->finance, 2, 'return', 'Revise the price');
        $data = $this->data();
        $data['revision'] = $other->revision;
        $data['terms'] = 'New unapproved terms';
        $other = $service->save($data, $this->staff, $other);
        $this->get(route('sales.documents.show', $other))->assertForbidden();
    }

    public function test_pending_department_approval_follows_active_manager_without_changing_snapshot(): void
    {
        $service = app(SalesDocumentService::class);
        $document = $service->submit($this->make('invoice'), $this->staff, 1);
        $new = User::factory()->create(['status' => 'active']);
        $this->financeUnit->update(['manager_id' => $new->id]);
        $this->actingAs($this->finance)->post(route('sales.documents.decide', $document), ['revision' => 2, 'decision' => 'approve'])->assertForbidden();
        $document = $service->decide($document, $new, 2, 'approve', 'Reviewed by current manager');
        $this->assertSame($this->financeUnit->id, $document->approval_policy[0]['id']);
        $this->assertSame($this->directorUnit->id, $document->approval_department_id);
        $this->actingAs($new)->get(route('sales.documents.show', $document))->assertOk();
    }

    public function test_replacing_an_unsent_approved_invoice_preserves_original_and_requires_fresh_approval(): void
    {
        $service = app(SalesDocumentService::class);
        $original = $service->submit($this->make('invoice'), $this->staff, 1);
        $original = $service->decide($original, $this->finance, 2, 'approve', null);
        $original = $service->decide($original, $this->director, 3, 'approve', null);
        $lines = $original->lines;
        $replacement = $service->convert($original, $this->staff, 4, 'invoice');
        $this->assertSame('draft', $replacement->status);
        $this->assertSame($original->id, $replacement->source_id);
        $this->assertNull($replacement->approved_at);
        $this->assertNull($replacement->approval_policy);
        $this->assertNull($replacement->taxDispatch);
        $this->assertSame('superseded', $original->fresh()->status);
        $data = $this->data('invoice');
        $data['subject'] = 'Replacement reviewed separately';
        $data['lines'][0]['unit_price'] = '1500';
        $replacement = $service->save($data, $this->staff, $replacement);
        $this->assertSame($lines, $original->fresh()->lines);
        $replacement = $service->submit($replacement, $this->staff, 2);
        $this->assertSame($this->financeUnit->id, $replacement->approval_department_id);
        $replacement = $service->decide($replacement, $this->finance, 3, 'approve', null);
        $replacement = $service->decide($replacement, $this->director, 4, 'approve', null);
        $this->assertSame('approved', $replacement->status);
        $this->assertSame(2, $original->events()->where('action', 'approved_step')->count());
        $this->assertSame(2, $replacement->events()->where('action', 'approved_step')->count());
    }

    public function test_report_totals_remain_exact_and_scoped_with_separate_document_kinds(): void
    {
        $a = $this->make('invoice');
        $a->update(['total_rial' => 9007199254740993]);
        $b = $this->make('invoice');
        $b->update(['total_rial' => 9007199254740993]);
        $this->make('quotation');
        $other = Customer::create(['department_id' => $this->financeUnit->id, 'owner_id' => $this->finance->id, 'name' => 'Private other unit', 'is_active' => true]);
        $hidden = $a->replicate();
        $hidden->customer_id = $other->id;
        $hidden->save();
        $response = $this->actingAs($this->staff)->get(route('sales.reports'));
        $response->assertOk()->assertInertia(fn ($page) => $page->component('Sales/Reports')->where('customers', 1)->has('documents', 2)->where('documents', fn ($rows) => collect($rows)->firstWhere('kind', 'invoice')['amount'] === '18014398509481986' && collect($rows)->firstWhere('kind', 'invoice')['count'] === 2));
        if ($dir = getenv('OFFICE_SALES_UI_DIR')) {
            file_put_contents($dir.'/reports.html', $response->getContent());
        }
        $this->actingAs(User::factory()->create(['status' => 'active']))->get(route('sales.reports'))->assertForbidden();
    }

    public function test_report_date_filter_and_invalid_ranges_are_checked(): void
    {
        $old = $this->make();
        $old->created_at = now()->subDays(10);
        $old->save();
        $this->make('invoice');
        $this->actingAs($this->staff)->get(route('sales.reports', ['from' => now()->subDay()->toDateString(), 'to' => now()->toDateString()]))->assertOk()->assertInertia(fn ($page) => $page->has('documents', 1)->where('documents.0.kind', 'invoice'));
        $this->get(route('sales.reports', ['from' => '2026-12-12', 'to' => '2026-12-01']))->assertSessionHasErrors('to');
    }
}
