<?php

namespace Tests\Feature\Modules\Sales;

use App\Core\Departments\Models\Department;
use App\Models\User;
use App\Modules\Sales\Models\Customer;
use App\Modules\Sales\Models\SalesDocument;
use App\Modules\Sales\Models\SalesSetting;
use App\Modules\Sales\Models\TaxProfile;
use App\Modules\Sales\Services\InvoiceReferenceService;
use App\Modules\Sales\Services\SalesCalculator;
use App\Modules\Sales\Services\SalesDocumentService;
use App\Modules\Sales\Tax\TaxGateway;
use App\Modules\Sales\Tax\TaxOutbox;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Support\TaxTestCredentials;
use Tests\TestCase;

class ReferencedInvoiceTest extends TestCase
{
    use RefreshDatabase;
    use TaxTestCredentials;

    private User $staff;

    private User $approver;

    private SalesDocument $original;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->staff = User::factory()->create(['status' => 'active']);
        $this->approver = User::factory()->create(['status' => 'active']);
        $unit = Department::create(['name' => 'Sales references', 'manager_id' => $this->staff->id, 'is_active' => true]);
        $configuration = SalesSetting::find(1)->configuration;
        $configuration['department_id'] = $unit->id;
        $configuration['currency'] = 'IRR';
        $configuration['approvals']['invoice'] = ['mode' => 'one', 'user_id' => $this->approver->id];
        SalesSetting::find(1)->update(['configuration' => $configuration]);
        $customer = Customer::create(['department_id' => $unit->id, 'owner_id' => $this->staff->id, 'name' => 'Reference customer', 'is_active' => true]);
        $totals = app(SalesCalculator::class)->calculate([['catalog_item_id' => null, 'kind' => 'goods', 'description' => 'Reference pump', 'unit' => 'piece', 'quantity' => '2.500', 'unit_price' => '1200', 'tax_service_id' => '1234567890123', 'tax_unit_code' => '1627', 'discount_bps' => 1000, 'tax_bps' => 900]], 'IRR', 'half_up');
        $this->original = SalesDocument::create($totals + ['kind' => 'invoice', 'subject' => 'Registered original', 'customer_id' => $customer->id, 'created_by' => $this->staff->id, 'status' => 'approved', 'currency' => 'IRR', 'rounding' => 'half_up', 'revision' => 3, 'issuer_snapshot' => ['name' => 'Synthetic seller', 'economic_code' => '12345678901'], 'customer_snapshot' => ['name' => 'Synthetic buyer', 'economic_code' => '12345678901'], 'tax_configuration' => ['invoice_type' => 1, 'buyer_type' => 2, 'settlement' => 1]]);
        TaxProfile::find(1)->update($this->syntheticTaxCredentials() + ['memory_id' => 'ABC123', 'signer_mode' => 'uploaded_key', 'sender_ids' => [$this->staff->id], 'inquirer_ids' => []]);
        DB::table('sales_tax_sequences')->insert(['memory_id' => 'ABC123', 'next_serial' => 50, 'created_at' => now(), 'updated_at' => now()]);
        $dispatch = app(TaxOutbox::class)->prepare($this->original, $this->staff, 3);
        $dispatch->update(['status' => 'registered', 'buyer_status' => 'APPROVED', 'sent_at' => now()->subSeconds(15), 'next_inquiry_at' => null]);
    }

    private function draft(string $subject, ?SalesDocument $parent = null): SalesDocument
    {
        $parent ??= $this->original;

        return app(SalesDocumentService::class)->referenceInvoice($parent, $this->staff, $parent->revision, $subject, 'Synthetic documented reason');
    }

    private function data(SalesDocument $doc): array
    {
        $lines = $doc->lines;
        foreach ($lines as &$line) {
            $line['unit_price'] = (string) $line['unit_price_rial'];
        }unset($line);

        return ['kind' => 'invoice', 'customer_id' => $doc->customer_id, 'subject' => $doc->subject, 'revision' => $doc->revision, 'tax_configuration' => $doc->tax_configuration, 'lines' => $lines];
    }

    private function approve(SalesDocument $doc): SalesDocument
    {
        $s = app(SalesDocumentService::class);
        $doc = $s->submit($doc, $this->staff, $doc->revision);

        return $s->decide($doc, $this->approver, $doc->revision, 'approve', 'Reviewed referenced invoice');
    }

    private function error(callable $action, string $field = 'reference'): void
    {
        try {
            $action();
            $this->fail('Expected validation failure');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey($field, $e->errors());
        }
    }

    private function changedCorrection(): SalesDocument
    {
        $draft = $this->draft('correction');
        $data = $this->data($draft);
        $data['lines'][0]['unit_price'] = '1300';

        return app(SalesDocumentService::class)->save($data, $this->staff, $draft);
    }

    private function registeredCorrection(): SalesDocument
    {
        $draft = $this->draft('correction');
        $data = $this->data($draft);
        $data['lines'][0]['unit_price'] = '1300';
        $doc = $this->approve(app(SalesDocumentService::class)->save($data, $this->staff, $draft));
        $row = app(TaxOutbox::class)->prepare($doc, $this->staff, $doc->revision);
        $row->update(['status' => 'registered', 'buyer_status' => 'AWAITING_REACTION', 'sent_at' => now()->subSeconds(15), 'next_inquiry_at' => null]);

        return $doc;
    }

    public function test_correction_keeps_reference_identity_and_requires_new_approval(): void
    {
        $draft = $this->draft('correction');
        $this->assertSame('draft', $draft->status);
        $this->assertNull($draft->approval_policy);
        $this->assertNull($draft->approved_at);
        $this->assertSame($this->original->id, $draft->reference_document_id);
        $this->assertSame($this->original->id, $draft->invoice_root_id);
        $data = $this->data($draft);
        $data['lines'][0]['unit_price'] = '1500';
        $doc = app(SalesDocumentService::class)->save($data, $this->staff, $draft);
        $doc = $this->approve($doc);
        $row = app(TaxOutbox::class)->prepare($doc, $this->staff, $doc->revision);
        $header = $row->payload['header'];
        $this->assertSame(2, $header['ins']);
        $this->assertSame($this->original->taxDispatch->tax_id, $header['irtaxid']);
        $this->assertNotSame($header['taxid'], $header['irtaxid']);
        foreach (['tob', 'bid', 'tinb', 'bpc'] as $field) {
            $this->assertArrayNotHasKey($field, $header);
        }
        $this->assertSame(1, $header['inty']);
        $this->assertSame(1, $header['inp']);
        $this->assertSame(1200, (int) $this->original->fresh()->lines[0]['unit_price_rial']);
        $this->assertSame('approved', $this->original->fresh()->status);
    }

    public function test_buyer_goods_ids_and_vat_are_immutable_in_correction(): void
    {
        $draft = $this->draft('correction');
        $service = app(SalesDocumentService::class);
        foreach (['tax_service_id' => '9999999999999', 'tax_bps' => 1000, 'reference_line' => 199] as $field => $value) {
            $data = $this->data($draft);
            $data['lines'][0][$field] = $value;
            $this->error(fn () => $service->save($data, $this->staff, $draft));
        }
        $data = $this->data($draft);
        $data['tax_configuration']['invoice_type'] = 2;
        $this->error(fn () => $service->save($data, $this->staff, $draft));
        $this->assertSame(1, $draft->fresh()->revision);
    }

    public function test_partial_return_contains_remaining_quantities_with_unchanged_unit_amounts(): void
    {
        $draft = $this->draft('return');
        $this->error(fn () => $this->approve($draft));
        $data = $this->data($draft);
        $data['lines'][0]['quantity'] = '1.500';
        $doc = $this->approve(app(SalesDocumentService::class)->save($data, $this->staff, $draft));
        $row = app(TaxOutbox::class)->prepare($doc, $this->staff, $doc->revision);
        $this->assertSame(4, $row->payload['header']['ins']);
        $this->assertEquals(1.5, $row->payload['body'][0]['am']);
        $this->assertSame(1200, $row->payload['body'][0]['fee']);
        $this->assertSame(1766, $row->payload['header']['tbill']);
    }

    public function test_return_rejects_price_increase_quantity_increase_and_empty_remainder(): void
    {
        $draft = $this->draft('return');
        $service = app(SalesDocumentService::class);
        foreach (['unit_price' => '1300', 'quantity' => '3.000'] as $field => $value) {
            $data = $this->data($draft);
            $data['lines'][0][$field] = $value;
            $this->error(fn () => $service->save($data, $this->staff, $draft));
        }
        $data = $this->data($draft);
        $data['lines'] = [];
        $this->error(fn () => $service->save($data, $this->staff, $draft), 'lines');
    }

    public function test_cancellation_has_only_minimal_header_and_preserves_original_snapshot(): void
    {
        $doc = $this->approve($this->draft('cancellation'));
        $row = app(TaxOutbox::class)->prepare($doc, $this->staff, $doc->revision);
        $header = $row->payload['header'];
        $this->assertSame(3, $header['ins']);
        $this->assertSame($this->original->taxDispatch->tax_id, $header['irtaxid']);
        $this->assertSame([], $row->payload['body']);
        foreach (['inty', 'inp', 'tob', 'bid', 'tinb', 'tprdis', 'tbill'] as $field) {
            $this->assertArrayNotHasKey($field, $header);
        }
        $this->assertSame($this->original->total_rial, $doc->total_rial);
        $this->assertSame('registered', $this->original->taxDispatch->fresh()->status);
        $row->update(['status' => 'registered']);
        $this->assertSame('cancelled', app(InvoiceReferenceService::class)->effect($this->original)['state']);
        if ($origin = getenv('OFFICE_SALES_UI_ORIGIN')) {
            URL::forceRootUrl($origin);
        }
        $response = $this->actingAs($this->staff)->get(route('sales.documents.show', $this->original));
        $response->assertOk()->assertInertia(fn ($page) => $page->where('fiscalEffect.state', 'cancelled'));
        if ($dir = getenv('OFFICE_SALES_UI_DIR')) {
            file_put_contents($dir.'/reference-cancelled-parent.html', $response->getContent());
        }

        $this->error(fn () => $this->draft('correction'));
        $this->error(fn () => $this->draft('cancellation'));
    }

    public function test_one_unresolved_reference_and_safe_withdrawal_preserve_history(): void
    {
        $draft = $this->draft('correction');
        $this->error(fn () => $this->draft('return'));
        app(SalesDocumentService::class)->withdrawReference($draft, $this->staff, 1, 'Mistaken draft');
        $this->assertSame('withdrawn', $draft->fresh()->status);
        $this->assertSame(1, $draft->events()->where('action', 'reference_withdrawn')->count());
        $this->assertSame('cancellation', $this->draft('cancellation')->invoice_subject);
        $this->assertSame('registered', $this->original->taxDispatch->status);
    }

    public function test_prepared_reference_can_be_withdrawn_but_uncertain_submission_cannot(): void
    {
        $doc = $this->approve($this->changedCorrection());
        $row = app(TaxOutbox::class)->prepare($doc, $this->staff, $doc->revision);
        $row->update(['status' => 'uncertain']);
        try {
            app(SalesDocumentService::class)->withdrawReference($doc, $this->staff, $doc->revision, 'Cannot cancel unknown send');
            $this->fail('Unknown send cannot be withdrawn');
        } catch (HttpException $e) {
            $this->assertSame(409, $e->getStatusCode());
        }
        $this->error(fn () => $this->draft('cancellation'));
        $row->update(['status' => 'prepared']);
        app(SalesDocumentService::class)->withdrawReference($doc, $this->staff, $doc->revision, 'Known unsent draft');
        $this->assertSame('withdrawn', $row->fresh()->status);
        $this->assertSame('cancellation', $this->draft('cancellation')->invoice_subject);
    }

    public function test_followup_to_correction_requires_buyer_acceptance_but_cancellation_does_not(): void
    {
        $correction = $this->registeredCorrection();
        $this->error(fn () => $this->draft('return', $correction));
        $this->assertSame('cancellation', $this->draft('cancellation', $correction)->invoice_subject);
    }

    public function test_accepted_replacement_never_revives_its_parent_when_later_cancelled(): void
    {
        $correction = $this->registeredCorrection();
        $row = $correction->taxDispatch()->first();
        $gateway = $this->mock(TaxGateway::class);
        $gateway->shouldReceive('buyerStatus')->once()->andReturnUsing(fn ($p, $id) => [['taxId' => $id, 'invoiceStatus' => 'APPROVED', 'error' => null]]);
        $row = app(TaxOutbox::class)->inquire($row, $this->staff);
        $this->assertNotNull($row->reference_accepted_at);
        $this->error(fn () => $this->draft('correction'));
        $cancel = $this->approve($this->draft('cancellation', $correction));
        $cancelRow = app(TaxOutbox::class)->prepare($cancel, $this->staff, $cancel->revision);
        $cancelRow->update(['status' => 'registered']);
        $this->assertSame('replaced', app(InvoiceReferenceService::class)->effect($this->original)['state']);
        if ($origin = getenv('OFFICE_SALES_UI_ORIGIN')) {
            URL::forceRootUrl($origin);
        }
        $response = $this->actingAs($this->staff)->get(route('sales.documents.show', $this->original));
        $response->assertOk()->assertInertia(fn ($page) => $page->where('fiscalEffect.state', 'replaced'));
        if ($dir = getenv('OFFICE_SALES_UI_DIR')) {
            file_put_contents($dir.'/reference-replaced-parent.html', $response->getContent());
        }

        $this->assertSame('cancelled', app(InvoiceReferenceService::class)->effect($correction)['state']);
        $this->error(fn () => $this->draft('correction'));
        $this->error(fn () => $this->draft('correction', $correction));
    }

    public function test_reference_routes_reject_outsiders_and_unsent_reference_targets(): void
    {
        $outsider = User::factory()->create(['status' => 'active']);
        TaxProfile::find(1)->update(['inquirer_ids' => [$outsider->id]]);
        $this->actingAs($outsider)->post(route('sales.documents.reference', $this->original), ['revision' => 3, 'invoice_subject' => 'correction', 'reason' => 'Not sales staff'])->assertForbidden();
        $this->original->taxDispatch()->update(['status' => 'uncertain']);
        $this->error(fn () => $this->draft('correction'));
    }

    public function test_reference_before_reference_issue_time_is_rejected_without_consuming_serial(): void
    {
        $doc = $this->approve($this->changedCorrection());
        $original = $this->original->taxDispatch;
        $original->update(['issued_at' => now()->addHour()]);
        $before = (int) DB::table('sales_tax_sequences')->value('next_serial');
        $this->error(fn () => app(TaxOutbox::class)->prepare($doc, $this->staff, $doc->revision));
        $this->assertSame($before, (int) DB::table('sales_tax_sequences')->value('next_serial'));
    }

    public function test_reference_rollback_refuses_to_delete_history(): void
    {
        $draft = $this->draft('correction');
        $migration = require database_path('migrations/2026_12_12_090000_add_referenced_sales_invoices.php');
        try {
            $migration->down();
            $this->fail('Reference history must survive');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('referenced fiscal invoice history', $e->getMessage());
        }
        $this->assertSame($this->original->id, $draft->fresh()->reference_document_id);
    }

    public function test_unchanged_correction_cannot_be_submitted_for_approval(): void
    {
        $draft = $this->draft('correction');
        $this->error(fn () => $this->approve($draft));
        $this->assertSame('draft', $draft->fresh()->status);
    }

    public function test_reference_editor_and_review_pages_keep_context_and_authorization(): void
    {
        if ($origin = getenv('OFFICE_SALES_UI_ORIGIN')) {
            URL::forceRootUrl($origin);
        }
        $capture = function ($name, $response) {
            if ($dir = getenv('OFFICE_SALES_UI_DIR')) {
                file_put_contents($dir.'/'.$name.'.html', $response->getContent());
            }
        };
        $response = $this->actingAs($this->staff)->get(route('sales.documents.show', $this->original));
        $response->assertOk()->assertInertia(fn ($page) => $page->where('referenceOptions.correction.allowed', true));
        $capture('reference-original', $response);
        foreach (['return', 'cancellation', 'correction'] as $subject) {
            $doc = $this->draft($subject);
            $response = $this->get(route('sales.documents.edit', $doc));
            $response->assertOk()->assertInertia(fn ($page) => $page->where('document.invoice_subject', $subject)->where('document.lines.0.reference_line', 0));
            $capture('reference-'.$subject.'-form', $response);
            $response = $this->get(route('sales.documents.show', $doc));
            $response->assertOk()->assertInertia(fn ($page) => $page->where('referenceSummary.tax_id', $this->original->taxDispatch->tax_id)->where('canWithdrawReference', true));
            $capture('reference-draft', $response);
            app(SalesDocumentService::class)->withdrawReference($doc, $this->staff, $doc->revision, 'Fixture only');
        }
        $doc = $this->changedCorrection();
        $submitted = app(SalesDocumentService::class)->submit($doc, $this->staff, $doc->revision);
        $this->actingAs($this->approver)->get(route('sales.documents.show', $submitted))->assertOk()->assertInertia(fn ($page) => $page->where('canApprove', true)->where('canEdit', false)->where('referenceSummary.canView', false));
        $this->get(route('sales.documents.show', $this->original))->assertForbidden();
    }

    public function test_return_can_remove_a_complete_line_while_retaining_other_source_lines(): void
    {
        $lines = $this->original->lines;
        $second = $lines[0];
        $second['tax_service_id'] = '1234567890124';
        $second['description'] = 'Second remaining pump';
        $lines[] = $second;
        foreach ($lines as &$line) {
            $line['unit_price'] = (string) $line['unit_price_rial'];
        }unset($line);
        $parent = $this->original->replicate();
        $parent->setRelations([]);
        $parent->fill(app(SalesCalculator::class)->calculate($lines, 'IRR', 'half_up'));
        $parent->save();
        $originalTax = app(TaxOutbox::class)->prepare($parent, $this->staff, 3);
        $originalTax->update(['status' => 'registered', 'buyer_status' => 'APPROVED']);
        $draft = $this->draft('return', $parent);
        $data = $this->data($draft);
        $data['lines'] = [$data['lines'][1]];
        $doc = $this->approve(app(SalesDocumentService::class)->save($data, $this->staff, $draft));
        $row = app(TaxOutbox::class)->prepare($doc, $this->staff, $doc->revision);
        $this->assertCount(1, $row->payload['body']);
        $this->assertSame('1234567890124', $row->payload['body'][0]['sstid']);
        $this->assertSame(1, $doc->lines[0]['reference_line']);
    }

    public function test_inactive_customer_and_changed_settings_do_not_rewrite_reference_identity(): void
    {
        $this->original->customer->update(['is_active' => false, 'name' => 'Changed after issuance']);
        $setting = SalesSetting::find(1);
        $config = $setting->configuration;
        $config['currency'] = 'IRT';
        $config['rounding'] = 'floor';
        $setting->update(['configuration' => $config]);
        $draft = $this->draft('correction');
        $data = $this->data($draft);
        $data['lines'][0]['unit_price'] = '1300';
        $doc = app(SalesDocumentService::class)->save($data, $this->staff, $draft);
        $this->assertSame('IRR', $doc->currency);
        $this->assertSame('half_up', $doc->rounding);
        $this->assertSame('Synthetic buyer', $doc->customer_snapshot['name']);
        $this->actingAs($this->staff)->get(route('sales.documents.edit', $doc))->assertOk()->assertInertia(fn ($page) => $page->where('settings.currency', 'IRR')->where('document.customer_snapshot.name', 'Synthetic buyer'));
    }
}
