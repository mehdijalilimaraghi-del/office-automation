<?php

namespace Tests\Feature\Modules\Operations;

use App\Core\Departments\Models\Department;
use App\Core\ExternalParties\Models\ExternalContact;
use App\Core\ExternalParties\Models\ExternalOrganization;
use App\Models\User;
use App\Modules\Operations\Models\OperationsSetting;
use App\Modules\Operations\Models\ProcurementCase;
use App\Modules\Operations\Services\ProcurementService;
use App\Modules\Operations\Services\RequestService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ProcurementTest extends TestCase
{
    use RefreshDatabase;

    private User $buyer;

    private User $employee;

    private User $approver;

    private Department $unit;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->buyer = User::factory()->create(['status' => 'active']);
        $this->employee = User::factory()->create(['status' => 'active']);
        $this->approver = User::factory()->create(['status' => 'active']);
        $this->unit = Department::create(['name' => 'Procurement', 'manager_id' => $this->buyer->id, 'is_active' => true]);
        $this->employee->departments()->attach($this->unit->id);
        $s = OperationsSetting::find(1);
        $c = $s->configuration;
        $c['procurement'] = ['department_id' => $this->unit->id, 'delegates' => []];
        $c['approval_policies']['purchase'] = [['type' => 'user', 'id' => $this->approver->id]];
        $c['approval_policies']['purchase_order'] = [['type' => 'user', 'id' => $this->approver->id]];
        $s->update(['configuration' => $c]);
    }

    private function procurementCase(): ProcurementCase
    {
        $s = app(RequestService::class);
        $r = $s->save($this->employee, ['kind' => 'purchase', 'title' => 'Purchase fixture', 'department_id' => $this->unit->id, 'payload' => ['currency' => 'IRR', 'items' => [['name' => 'Goods', 'quantity' => '2', 'unit_price' => '100']]]]);
        $s->submit($this->employee, $r, 1);
        $s->decide($this->approver, $r->fresh(), 2, 'approve', null);

        return app(ProcurementService::class)->create($this->buyer, ['request_id' => $r->id]);
    }

    private function quoteData(ProcurementCase $case): array
    {
        $supplier = ExternalOrganization::create(['name' => 'Supplier fixture', 'status' => 'active']);

        return ['case_revision' => $case->revision, 'external_organization_id' => $supplier->id, 'reference' => 'Q-001', 'currency' => 'IRT', 'lines' => [['name' => 'Goods', 'quantity' => '2.500', 'unit_price' => '100.5', 'discount_bps' => 0, 'tax_bps' => 1000]], 'valid_until' => now('Asia/Tehran')->addDays(3)->toDateString(), 'delivery_days' => 5, 'terms' => 'Synthetic terms'];
    }

    public function test_quote_order_uses_exact_totals_and_final_approval_is_separate_from_request(): void
    {
        $case = $this->procurementCase();
        $service = app(ProcurementService::class);
        $quote = $service->quote($this->buyer, $case, $this->quoteData($case));
        $this->assertSame('2764', $quote->total_rial);
        $case->refresh();
        $order = $service->order($this->buyer, $case, $quote, $case->revision, 'Best delivery and price');
        $this->assertSame('draft', $order->status);
        $this->assertSame('purchase_order', $order->kind);
        $this->assertSame('approved', $case->request->status);
        $this->assertSame('2764', $order->payload['total_rial']);
        $rs = app(RequestService::class);
        $rs->submit($this->buyer, $order, 1);
        $rs->decide($this->approver, $order->fresh(), 2, 'approve', null);
        $this->assertSame('ordered', $case->fresh()->status);
        $this->assertSame('fulfilled', $case->request->fresh()->status);
    }

    public function test_rejected_order_reopens_case_without_modifying_quote_or_old_request(): void
    {
        $case = $this->procurementCase();
        $service = app(ProcurementService::class);
        $quote = $service->quote($this->buyer, $case, $this->quoteData($case));
        $order = $service->order($this->buyer, $case->fresh(), $quote, $case->fresh()->revision, 'Selection');
        $rs = app(RequestService::class);
        $rs->submit($this->buyer, $order, 1);
        $rs->decide($this->approver, $order->fresh(), 2, 'reject', 'Select a different supplier');
        $this->assertNull($case->fresh()->order_request_id);
        $this->assertSame('approved', $case->request->status);
        $this->assertSame(1, $quote->fresh()->revision);
        $this->assertSame('rejected', $order->fresh()->status);
    }

    public function test_supplier_contact_mismatch_is_rejected_without_writing_quote(): void
    {
        $case = $this->procurementCase();
        $v = $this->quoteData($case);
        $different = ExternalOrganization::create(['name' => 'Different supplier', 'status' => 'active']);
        $contact = ExternalContact::create(['external_organization_id' => $different->id, 'name' => 'Different person', 'status' => 'active']);
        $v['external_contact_id'] = $contact->id;
        try {
            app(ProcurementService::class)->quote($this->buyer, $case, $v);
            $this->fail('Mismatched contact accepted');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('external_contact_id', $e->errors());
        }
        $this->assertSame(0, $case->quotes()->count());
    }

    public function test_non_procurement_employee_cannot_open_case_and_duplicate_case_is_idempotent(): void
    {
        $case = $this->procurementCase();
        $this->actingAs($this->employee)->get(route('operations.procurement.show', $case))->assertForbidden();
        $same = app(ProcurementService::class)->create($this->buyer, ['request_id' => $case->request_id]);
        $this->assertSame($case->id, $same->id);
        $this->assertSame(1, ProcurementCase::count());
    }

    public function test_large_quote_total_is_serialized_as_exact_string(): void
    {
        $case = $this->procurementCase();
        $v = $this->quoteData($case);
        $v['currency'] = 'IRR';
        $v['lines'] = array_fill(0, 99, ['name' => 'High value item', 'quantity' => '1000', 'unit_price' => '100000000000', 'discount_bps' => 0, 'tax_bps' => 10000]);
        $v['lines'][] = ['name' => 'One Rial', 'quantity' => '1', 'unit_price' => '1', 'discount_bps' => 0, 'tax_bps' => 0];
        $quote = app(ProcurementService::class)->quote($this->buyer, $case, $v);
        $this->assertSame('19800000000000001', $quote->total_rial);
        $this->assertSame('19800000000000001', $quote->toArray()['total_rial']);
    }
}
