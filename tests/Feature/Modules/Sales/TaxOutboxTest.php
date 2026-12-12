<?php

namespace Tests\Feature\Modules\Sales;

use App\Core\Departments\Models\Department;
use App\Models\User;
use App\Modules\Sales\Models\Customer;
use App\Modules\Sales\Models\SalesDocument;
use App\Modules\Sales\Models\SalesSetting;
use App\Modules\Sales\Models\TaxProfile;
use App\Modules\Sales\Services\SalesCalculator;
use App\Modules\Sales\Services\SalesDocumentService;
use App\Modules\Sales\Tax\TaxGateway;
use App\Modules\Sales\Tax\TaxInvoiceMapper;
use App\Modules\Sales\Tax\TaxJose;
use App\Modules\Sales\Tax\TaxOutbox;
use App\Modules\Sales\Tax\TaxTransportException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Support\TaxTestCredentials;
use Tests\TestCase;

class TaxOutboxTest extends TestCase
{
    use RefreshDatabase;
    use TaxTestCredentials;

    private User $sender;

    private SalesDocument $document;

    protected function setUp(): void
    {
        parent::setUp();
        $this->sender = User::factory()->create(['status' => 'active']);
        $unit = Department::create(['name' => 'Sales test', 'manager_id' => $this->sender->id, 'is_active' => true]);
        $configuration = SalesSetting::find(1)->configuration;
        $configuration['department_id'] = $unit->id;
        SalesSetting::find(1)->update(['configuration' => $configuration]);
        $customer = Customer::create(['department_id' => $unit->id, 'owner_id' => $this->sender->id, 'name' => 'Synthetic customer', 'is_active' => true]);
        $totals = app(SalesCalculator::class)->calculate([['quantity' => '2.500', 'unit_price' => '1200', 'description' => 'Synthetic pump', 'kind' => 'goods', 'unit' => 'piece', 'tax_unit_code' => '1627', 'tax_service_id' => '1234567890123', 'discount_bps' => 1000, 'tax_bps' => 900]], 'IRR', 'half_up');
        $this->document = SalesDocument::create($totals + ['kind' => 'invoice', 'subject' => 'Synthetic invoice', 'customer_id' => $customer->id, 'created_by' => $this->sender->id, 'status' => 'approved', 'currency' => 'IRR', 'rounding' => 'half_up', 'revision' => 3, 'issuer_snapshot' => ['name' => 'Synthetic seller', 'economic_code' => '12345678901'], 'customer_snapshot' => ['name' => 'Synthetic buyer', 'national_id' => '12345678901', 'economic_code' => '12345678901', 'postal_code' => '1234567890'], 'tax_configuration' => ['invoice_type' => 1, 'buyer_type' => 2, 'settlement' => 1]]);
        TaxProfile::find(1)->update($this->syntheticTaxCredentials() + ['memory_id' => 'ABC123', 'signer_mode' => 'uploaded_key', 'sender_ids' => [$this->sender->id], 'inquirer_ids' => []]);
        DB::table('sales_tax_sequences')->insert(['memory_id' => 'ABC123', 'next_serial' => 50, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_preparation_is_idempotent_and_reserves_one_persistent_serial(): void
    {
        $service = app(TaxOutbox::class);
        $a = $service->prepare($this->document, $this->sender, 3);
        $b = $service->prepare($this->document, $this->sender, 3);
        $this->assertSame($a->id, $b->id);
        $this->assertSame(50, $a->serial);
        $this->assertSame(51, (int) DB::table('sales_tax_sequences')->value('next_serial'));
        $this->assertSame(22, strlen($a->tax_id));
        $this->assertSame('0000000032', $a->payload['header']['inno']);
        $this->assertSame($a->tax_id, $a->payload['header']['taxid']);
        $this->assertArrayNotHasKey('payload', $a->toArray());
    }

    public function test_invalid_invoice_does_not_consume_a_serial(): void
    {
        $this->document->update(['issuer_snapshot' => ['economic_code' => '']]);
        try {
            app(TaxOutbox::class)->prepare($this->document, $this->sender, 3);
            $this->fail('Expected validation failure');
        } catch (ValidationException) {
            $this->assertSame(50, (int) DB::table('sales_tax_sequences')->value('next_serial'));
            $this->assertDatabaseCount('sales_tax_dispatches', 0);
        }
    }

    public function test_unapproved_invoice_and_unassigned_user_cannot_submit(): void
    {
        $outsider = User::factory()->create(['status' => 'active']);
        try {
            app(TaxOutbox::class)->prepare($this->document, $outsider, 3);
            $this->fail('Expected permission failure');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
        $this->document->update(['status' => 'draft']);
        try {
            app(TaxOutbox::class)->prepare($this->document, $this->sender, 3);
            $this->fail('Expected approval failure');
        } catch (HttpException $e) {
            $this->assertSame(409, $e->getStatusCode());
        }
    }

    public function test_successful_ack_prevents_duplicate_submission(): void
    {
        $gateway = $this->mock(TaxGateway::class);
        $gateway->shouldReceive('submit')->once()->andReturnUsing(fn ($profile, $uid, $invoice) => ['result' => [['uid' => $uid, 'referenceNumber' => 'ref-synthetic']]]);
        $service = app(TaxOutbox::class);
        $d = $service->prepare($this->document, $this->sender, 3);
        $d = $service->send($d, $this->sender);
        $this->assertSame('pending', $d->status);
        $this->assertSame('ref-synthetic', $d->reference_number);
        try {
            $service->send($d, $this->sender);
            $this->fail('Expected duplicate prevention');
        } catch (HttpException $e) {
            $this->assertSame(409, $e->getStatusCode());
        }
    }

    public function test_uncertain_submission_is_inquired_without_resending_or_changing_tax_id(): void
    {
        $gateway = $this->mock(TaxGateway::class);
        $gateway->shouldReceive('submit')->once()->andThrow(new TaxTransportException(true));
        $gateway->shouldReceive('inquiry')->once()->andReturnUsing(fn ($profile, $uid, $start, $end) => [['uid' => $uid, 'fiscalId' => 'ABC123', 'status' => 'SUCCESS', 'referenceNumber' => 'registered-ref', 'data' => []]]);
        $service = app(TaxOutbox::class);
        $row = $service->prepare($this->document, $this->sender, 3);
        $uid = $row->request_uid;
        $taxId = $row->tax_id;
        $row = $service->send($row, $this->sender);
        $this->assertSame('uncertain', $row->status);
        $this->travel(11)->seconds();
        $row = $service->inquire($row, $this->sender);
        $this->assertSame('registered', $row->status);
        $this->assertSame($uid, $row->request_uid);
        $this->assertSame($taxId, $row->tax_id);
        $this->assertNull($row->buyer_status);
        $this->assertTrue($row->next_inquiry_at->isFuture());
    }

    public function test_read_only_inquiry_is_not_sent_too_early_or_for_unmatched_fiscal_id(): void
    {
        $gateway = $this->mock(TaxGateway::class);
        $gateway->shouldReceive('submit')->once()->andThrow(new TaxTransportException(true));
        $gateway->shouldReceive('inquiry')->once()->andReturnUsing(fn ($profile, $uid) => [['uid' => $uid, 'fiscalId' => 'WRONG1', 'status' => 'SUCCESS']]);
        $service = app(TaxOutbox::class);
        $row = $service->send($service->prepare($this->document, $this->sender, 3), $this->sender);
        $service->inquire($row, $this->sender);
        $this->assertSame(0, $row->fresh()->inquiry_attempts);
        $this->travel(11)->seconds();
        $row = $service->inquire($row, $this->sender);
        $this->assertSame('uncertain', $row->status);
        $this->assertSame('inquiry_unmatched', $row->error_code);
    }

    public function test_missing_acknowledgement_is_uncertain_not_successful(): void
    {
        $gateway = $this->mock(TaxGateway::class);
        $gateway->shouldReceive('submit')->once()->andReturn(['result' => [['uid' => 'another-request', 'referenceNumber' => 'ref']]]);
        $s = app(TaxOutbox::class);
        $row = $s->send($s->prepare($this->document, $this->sender, 3), $this->sender);
        $this->assertSame('uncertain', $row->status);
    }

    public function test_known_preflight_failure_keeps_same_prepared_request_for_manual_retry(): void
    {
        $gateway = $this->mock(TaxGateway::class);
        $gateway->shouldReceive('submit')->once()->andThrow(new TaxTransportException(false));
        $s = app(TaxOutbox::class);
        $row = $s->prepare($this->document, $this->sender, 3);
        $uid = $row->request_uid;
        $row = $s->send($row, $this->sender);
        $this->assertSame('prepared', $row->status);
        $this->assertSame($uid, $row->request_uid);
        $this->assertNull($row->next_inquiry_at);
    }

    public function test_buyer_reaction_is_separate_from_successful_tax_registration(): void
    {
        $gateway = $this->mock(TaxGateway::class);
        $gateway->shouldReceive('submit')->once()->andThrow(new TaxTransportException(true));
        $gateway->shouldReceive('inquiry')->once()->andReturnUsing(fn ($p, $uid) => [['uid' => $uid, 'fiscalId' => 'ABC123', 'status' => 'SUCCESS']]);
        $gateway->shouldReceive('buyerStatus')->once()->andReturnUsing(fn ($p, $id) => [['taxId' => $id, 'invoiceStatus' => 'REJECTED', 'article6Status' => 'NOT_EXCEEDED', 'error' => null]]);
        $s = app(TaxOutbox::class);
        $row = $s->send($s->prepare($this->document, $this->sender, 3), $this->sender);
        $this->travel(11)->seconds();
        $row = $s->inquire($row, $this->sender);
        $this->assertSame('registered', $row->status);
        $this->travel(11)->seconds();
        $row = $s->inquire($row, $this->sender);
        $this->assertSame('registered', $row->status);
        $this->assertSame('REJECTED', $row->buyer_status);
        $this->assertNull($row->next_inquiry_at);
    }

    public function test_credit_and_mixed_payments_use_net_amount_without_vat(): void
    {
        $mapper = app(TaxInvoiceMapper::class);
        $this->document->tax_configuration = ['invoice_type' => 1, 'buyer_type' => 2, 'settlement' => 2];
        $payload = $mapper->map($this->document, 'ABC123', 1, now());
        $this->assertSame(2700, $payload['header']['insp']);
        $this->assertSame(0, $payload['header']['cap']);
        $this->assertSame(0, $payload['header']['tvop']);
        $this->document->tax_configuration = ['invoice_type' => 1, 'buyer_type' => 2, 'settlement' => 3, 'cash_rial' => '1350'];
        $payload = $mapper->map($this->document, 'ABC123', 1, now());
        $this->assertSame(1350, $payload['header']['cap']);
        $this->assertSame(1350, $payload['header']['insp']);
        $this->assertSame(122, $payload['header']['tvop']);
    }

    public function test_inquirer_outside_sales_can_view_invoice_but_cannot_send_or_access_customer(): void
    {
        $reader = User::factory()->create(['status' => 'active']);
        TaxProfile::find(1)->update(['inquirer_ids' => [$reader->id]]);
        $this->actingAs($reader)->get(route('sales.documents.show', $this->document))->assertOk();
        $this->get(route('sales.customers.show', $this->document->customer_id))->assertForbidden();
        $this->post(route('sales.tax.send', $this->document), ['revision' => 3, 'confirm' => true])->assertForbidden();
    }

    public function test_integer_quantities_keep_same_payload_hash_after_database_roundtrip(): void
    {
        $lines = $this->document->lines;
        $lines[0]['quantity'] = '2';
        $lines[0]['unit_price'] = (string) $lines[0]['unit_price_rial'];
        $this->document->update(app(SalesCalculator::class)->calculate($lines, 'IRR', 'half_up'));
        $gateway = $this->mock(TaxGateway::class);
        $service = app(TaxOutbox::class);
        $row = $service->prepare($this->document, $this->sender, 3)->fresh();
        $this->assertSame($row->payload_hash, hash('sha256', TaxJose::json($row->payload)));
        $gateway->shouldReceive('submit')->once()->andReturnUsing(fn ($p, $uid) => ['result' => [['uid' => $uid, 'referenceNumber' => 'whole-quantity-ref']]]);
        $this->assertSame('pending', $service->send($row, $this->sender)->status);
    }

    public function test_payload_tampering_is_rejected_before_network_call(): void
    {
        $gateway = $this->mock(TaxGateway::class);
        $gateway->shouldNotReceive('submit');
        $s = app(TaxOutbox::class);
        $row = $s->prepare($this->document, $this->sender, 3);
        $row->update(['payload' => ['tampered' => true]]);
        try {
            $s->send($row, $this->sender);
            $this->fail('Expected hash guard');
        } catch (HttpException $e) {
            $this->assertSame(409, $e->getStatusCode());
        }
    }

    public function test_registered_invoice_cannot_be_replaced_as_a_new_original_but_rejected_invoice_can(): void
    {
        $row = app(TaxOutbox::class)->prepare($this->document, $this->sender, 3);
        $payload = $row->payload;
        $row->update(['status' => 'registered']);
        $service = app(SalesDocumentService::class);
        try {
            $service->convert($this->document, $this->sender, 3, 'invoice');
            $this->fail('Registered invoice must use its legal correction flow');
        } catch (HttpException $e) {
            $this->assertSame(409, $e->getStatusCode());
        }
        $this->assertSame('approved', $this->document->fresh()->status);
        $row->update(['status' => 'rejected']);
        $replacement = $service->convert($this->document, $this->sender, 3, 'invoice');
        $this->assertSame('draft', $replacement->status);
        $this->assertNull($replacement->taxDispatch);
        $this->assertSame('superseded', $this->document->fresh()->status);
        $this->assertSame($payload, $row->fresh()->payload);
        $this->assertSame($this->document->id, $row->fresh()->document_id);
    }

    public function test_tax_workspace_does_not_expose_private_payload_or_raw_receipt(): void
    {
        $row = app(TaxOutbox::class)->prepare($this->document, $this->sender, 3);
        $row->update(['status' => 'rejected', 'receipt' => ['private_debug' => 'synthetic-not-for-page', 'data' => ['error' => [['code' => 'synthetic-unit', 'message' => 'واحد اندازه‌گیری را بررسی کنید.']]]]]);
        if (getenv('OFFICE_SALES_UI_ORIGIN')) {
            URL::forceRootUrl(getenv('OFFICE_SALES_UI_ORIGIN'));
        }
        $response = $this->actingAs($this->sender)->get(route('sales.tax.index'));
        $response->assertOk()->assertInertia(fn ($page) => $page->component('Sales/TaxInvoices')->has('documents.data', 1)->missing('documents.data.0.tax_dispatch.payload')->missing('documents.data.0.tax_dispatch.receipt.private_debug')->where('documents.data.0.tax_dispatch.receipt.data.error.0.code', 'synthetic-unit'));
        $this->assertStringNotContainsString('synthetic-not-for-page', $response->getContent());
        if ($dir = getenv('OFFICE_SALES_UI_DIR')) {
            file_put_contents($dir.'/tax-invoices.html', $response->getContent());
        }
    }

    public function test_stale_inquiry_response_cannot_overwrite_a_newer_claim_result(): void
    {
        $gateway = $this->mock(TaxGateway::class);
        $service = app(TaxOutbox::class);
        $row = $service->prepare($this->document, $this->sender, 3);
        $row->update(['status' => 'uncertain', 'sent_at' => now()->subSeconds(15)]);
        $gateway->shouldReceive('inquiry')->once()->andReturnUsing(function ($profile, $uid) use ($row) {
            $newer = $row->fresh();
            $newer->update(['inquiry_attempts' => $newer->inquiry_attempts + 1, 'inquiry_locked_until' => now()->addMinutes(2), 'status' => 'registered', 'receipt' => ['newer_result' => true]]);

            return [['uid' => $uid, 'fiscalId' => 'ABC123', 'status' => 'FAILED']];
        });
        $result = $service->inquire($row, $this->sender);
        $this->assertSame('registered', $result->status);
        $this->assertTrue($result->receipt['newer_result']);
        $this->assertNotNull($result->inquiry_locked_until);
    }
}
