<?php

namespace Tests\Feature\Modules\Payroll;

use App\Core\Departments\Models\Department;
use App\Models\User;
use App\Modules\Payroll\Models\LegacyRow;
use App\Modules\Payroll\Models\Payslip;
use App\Modules\Payroll\Services\PayrollWriter;
use App\Modules\Payroll\Services\PayrollSettlement;
use App\Modules\Payroll\Services\PayslipPrintData;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PayrollPrintTest extends TestCase
{
    use RefreshDatabase;

    private User $staff;
    private User $employee;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->staff = User::factory()->create(['status' => 'active']);
        $this->employee = User::factory()->create(['status' => 'active']);
        $unit = Department::create(['name' => 'Financial test', 'manager_id' => $this->staff->id, 'is_active' => true]);
        $this->employee->departments()->attach($unit);
        DB::table('payroll_settings')->where('id', 1)->update(['department_id' => $unit->id]);
    }

    private function slip(): Payslip
    {
        $writer = app(PayrollWriter::class);
        $writer->save($this->staff, $this->employee, 1405, 1, 0, 'salary', [
            'Type' => 3, 'Base' => 100000, 'Karkard' => 30, 'Sanavat' => 1000,
            'BimeDastmozd' => 80000, 'KarkardBime' => 30, 'BimeMazaya' => 10000, 'Maskan' => 20000,
        ], 0);
        $writer->save($this->staff, $this->employee, 1405, 1, 0, 'summary', ['OverTime' => 0], 0);
        DB::table('payroll_tax_brackets')->insert(['year' => 1405, 'level' => 1, 'lower_amount' => 0,
            'upper_amount' => null, 'percent' => 0, 'previous_tax' => 0]);

        return $writer->publish($this->staff, $this->employee, 1405, 1);
    }

    public function test_print_identity_uses_only_the_linked_employee_and_freezes_insurance_amounts(): void
    {
        LegacyRow::create(['source_table' => 'Employee', 'source_id' => '7', 'legacy_employee_id' => 7,
            'payload' => ['Name' => 'مینا', 'Last Name' => 'آزمایشی', 'Education' => 2, 'Gender' => 0,
                'Post' => 'کارشناس', 'Bank Number' => '123456789'], 'fingerprint' => str_repeat('a', 64)]);
        DB::table('payroll_employee_links')->insert(['user_id' => $this->employee->id, 'legacy_employee_id' => 7,
            'linked_by' => $this->staff->id, 'created_at' => now(), 'updated_at' => now()]);
        $slip = $this->slip();
        $this->assertSame('لیسانس', $slip->snapshot['print_details']['education']);
        $this->assertSame('خانم', $slip->snapshot['print_details']['gender']);
        $this->assertSame('123456789', $slip->snapshot['print_details']['bank_account']);
        $this->assertSame(2370000, $slip->snapshot['insurance_print']['income']['base']);
        $this->assertSame(30000, $slip->snapshot['insurance_print']['income']['seniority']);
        $this->assertSame(168700, $slip->snapshot['insurance_print']['employee_insurance']);
        $this->actingAs($this->staff)->putJson(route('payroll.print.profile', $this->employee), [
            'revision' => 0, 'education' => 'دکترا', 'gender' => 'خانم', 'bank_account' => '987', 'iban' => 'IR123',
        ])->assertOk();
        $this->assertSame('دکترا', app(PayslipPrintData::class)->slip($slip)['print_details']['education']);
        $this->assertSame('لیسانس', $slip->fresh()->snapshot['print_details']['education']);
    }

    public function test_batch_and_payment_allocation_are_staff_only_and_validate_totals(): void
    {
        $slip = $this->slip();
        $batch = ['year' => 1405, 'month' => 1, 'variant' => 'insurance', 'paper' => 'bulk', 'users' => [$this->employee->id]];
        $this->actingAs($this->employee)->post(route('payroll.print.batch'), $batch)->assertForbidden();
        $this->putJson(route('payroll.print.allocation', $slip), ['company' => 1, 'revision' => 0])->assertForbidden();
        $this->actingAs($this->staff)->post(route('payroll.print.batch'), $batch)->assertInertia(fn (Assert $p) =>
            $p->component('Payroll/PrintBatch')->where('variant', 'insurance')->where('paper', 'bulk'));
        $this->putJson(route('payroll.print.allocation', $slip), ['company' => $slip->snapshot['net'] + 1, 'revision' => 0])->assertUnprocessable();
        $this->putJson(route('payroll.print.allocation', $slip), ['company' => 1000000, 'revision' => 0])->assertOk();
        $allocation = app(PayslipPrintData::class)->allocation($slip);
        $this->assertTrue($allocation['confirmed']);
        $this->assertSame($slip->snapshot['net'], $allocation['company'] + $allocation['personal']);
        $this->putJson(route('payroll.print.allocation', $slip), ['company' => 100, 'revision' => 0])->assertConflict();
    }

    public function test_settlement_is_reviewed_calculated_and_printable_without_changing_salary(): void
    {
        $slip = $this->slip();
        $values = ['year' => 1405, 'month' => 1, 'daily' => 100000, 'bonus_daily' => 100000,
            'minimum_daily' => 80000, 'worked_days' => 30, 'service_days' => 365, 'leave_days' => 2.5,
            'paid_bonus' => 0, 'paid_severance' => 100000, 'paid_leave' => 0];
        $this->actingAs($this->employee)->postJson(route('payroll.print.settlement.preview', $this->employee), $values)->assertForbidden();
        $this->actingAs($this->staff)->postJson(route('payroll.print.settlement.preview', $this->employee), $values)
            ->assertOk()->assertJsonPath('gross.severance', 3000000)->assertJsonPath('remaining.severance', 2900000)
            ->assertJsonPath('remaining.leave', 250000);
        $this->putJson(route('payroll.print.settlement.save', $this->employee), $values + ['revision' => 0, 'reviewed' => false])
            ->assertUnprocessable();
        $this->putJson(route('payroll.print.settlement.save', $this->employee), $values + ['revision' => 0, 'reviewed' => true])->assertOk();
        $this->post(route('payroll.print.batch'), ['year' => 1405, 'month' => 1, 'variant' => 'settlement',
            'paper' => 'a4', 'users' => [$this->employee->id]])->assertInertia(fn (Assert $p) =>
            $p->component('Payroll/PrintBatch')->where('sheets.0.settlement.result.remaining.leave', 250000));
        $this->assertSame($slip->snapshot, $slip->fresh()->snapshot);
    }

    public function test_settlement_defaults_use_recorded_service_and_leave_without_inventing_missing_balances(): void
    {
        $writer = app(PayrollWriter::class);
        $writer->save($this->staff, $this->employee, 1404, 12, 0, 'salary', ['Type' => 3, 'Base' => 100, 'Karkard' => 20], 0);
        $writer->save($this->staff, $this->employee, 1405, 1, 0, 'salary', ['Type' => 3, 'Base' => 200, 'Sanavat' => 10, 'Karkard' => 31], 0);
        $service = app(PayrollSettlement::class);
        $this->assertNull($service->defaults($this->employee->id, 1405, 1)['leave_days']);
        $writer->save($this->staff, $this->employee, 1405, 1, 0, 'summary', ['Leave' => 1], 0);
        $defaults = $service->defaults($this->employee->id, 1405, 1);
        $this->assertSame(31, $defaults['worked_days']);
        $this->assertSame(51, $defaults['service_days']);
        $this->assertSame(210, $defaults['daily']);
        $this->assertSame(1.17, $defaults['leave_days']);
        $this->actingAs($this->employee)->get(route('payroll.print.center'))->assertForbidden();
        $this->actingAs($this->staff)->get(route('payroll.print.center', ['year' => 1405, 'month' => 1]))
            ->assertInertia(fn (Assert $p) => $p->component('Payroll/PrintCenter')->where('people.0.id', $this->employee->id));
    }

    public function test_invalid_insurance_days_cannot_be_published_or_printed(): void
    {
        app(PayrollWriter::class)->save($this->staff, $this->employee, 1405, 1, 0, 'salary', [
            'Type' => 3, 'Base' => 100, 'Karkard' => 30, 'BimeDastmozd' => 100, 'KarkardBime' => 1000000000000,
        ], 0);
        $this->assertNull(app(PayslipPrintData::class)->insurance($this->employee->id, 1405, 1));
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        app(\App\Modules\Payroll\Services\PayrollCalculator::class)->preview($this->employee->id, 1405, 1);
    }
}
