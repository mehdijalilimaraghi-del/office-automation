<?php

namespace Tests\Feature\Modules\Payroll;

use App\Core\Departments\Models\Department;
use App\Core\Roles\Models\Role;
use App\Models\User;
use App\Modules\Payroll\Models\LegacyRow;
use App\Modules\Payroll\Models\PayrollEntry;
use App\Modules\Payroll\Models\Payslip;
use App\Modules\Payroll\Services\AttendanceWorkbook;
use App\Modules\Payroll\Services\PayrollAccess;
use App\Modules\Payroll\Services\PayrollCalendar;
use App\Modules\Payroll\Services\PayrollWriter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PayrollWorkspaceTest extends TestCase
{
    use RefreshDatabase;

    private User $manager;

    private User $employee;

    private User $other;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->manager = User::factory()->create(['status' => 'active']);
        $this->employee = User::factory()->create(['status' => 'active']);
        $this->other = User::factory()->create(['status' => 'active']);
        $unit = Department::create(['name' => 'Payroll test', 'manager_id' => $this->manager->id, 'is_active' => true]);
        $this->employee->departments()->attach($unit->id);
        DB::table('payroll_settings')->where('id', 1)->update(['department_id' => $unit->id]);
    }

    public function test_employee_only_sees_published_own_slips_and_cannot_edit(): void
    {
        $this->actingAs($this->employee)->get(route('payroll.index'))->assertRedirect(route('payroll.mine'));
        $this->post(route('payroll.entries.save'), [])->assertForbidden();
        $this->get(route('payroll.settings'))->assertForbidden();
        $this->get(route('payroll.mine'))->assertOk();
        $slip = Payslip::create(['user_id' => $this->other->id, 'year' => 1405, 'month' => 1,
            'snapshot' => ['net' => 123], 'published_by' => $this->manager->id]);
        $this->get(route('payroll.slip', $slip))->assertNotFound();
    }

    public function test_manager_saves_calculates_and_publishes_an_immutable_private_slip(): void
    {
        $writer = app(PayrollWriter::class);
        $writer->save($this->manager, $this->employee, 1405, 1, 0, 'salary',
            ['Type' => 4, 'Base' => 100000, 'Karkard' => 30, 'BimeDastmozd' => 0], 0);
        $writer->save($this->manager, $this->employee, 1405, 1, 0, 'summary',
            ['OverTime' => 0, 'UnderTime' => 0, 'Mission' => 0, 'Leave' => 0], 0);
        DB::table('payroll_tax_brackets')->insert(['year' => 1405, 'level' => 1, 'lower_amount' => 0, 'upper_amount' => null, 'percent' => 0, 'previous_tax' => 0]);
        $slip = $writer->publish($this->manager, $this->employee, 1405, 1);
        $this->assertSame(3000000, $slip->snapshot['net']);
        $this->assertStringNotContainsString('3000000', DB::table('payroll_payslips')->value('snapshot'));
        $this->actingAs($this->employee)->get(route('payroll.slip', $slip))->assertOk();
        $this->actingAs($this->manager)->post(route('payroll.entries.save'), [
            'user_id' => $this->employee->id, 'year' => 1405, 'month' => 1, 'day' => 0, 'kind' => 'summary',
            'revision' => 1, 'payload' => ['OverTime' => 5, 'UnderTime' => 0, 'Leave' => 0, 'Mission' => 0],
        ])->assertSessionHasErrors('period');
    }

    public function test_missing_tax_configuration_prevents_publication(): void
    {
        $writer = app(PayrollWriter::class);
        $writer->save($this->manager, $this->employee, 1405, 2, 0, 'salary',
            ['Type' => 3, 'Base' => 100000, 'Karkard' => 30, 'BimeDastmozd' => 100000, 'KarkardBime' => 30], 0);
        $this->actingAs($this->manager)->post(route('payroll.publish'), [
            'user_id' => $this->employee->id, 'year' => 1405, 'month' => 2, 'reviewed' => true,
        ])->assertSessionHasErrors('period');
        $this->assertDatabaseCount('payroll_payslips', 0);
    }

    public function test_legacy_employees_are_created_as_inactive_users_without_manual_linking(): void
    {
        $role = Role::create(['name' => 'System admin', 'code' => 'SYSTEM_ADMIN', 'is_active' => true, 'is_system' => true]);
        $this->manager->roles()->attach($role);
        LegacyRow::create(['source_table' => 'Employee', 'source_id' => '7', 'legacy_employee_id' => 7,
            'payload' => ['Id_Em' => 7, 'Name' => 'Synthetic', 'Last Name' => 'Employee'], 'fingerprint' => str_repeat('a', 64)]);
        LegacyRow::create(['source_table' => 'Data', 'source_id' => '9', 'legacy_employee_id' => 7,
            'payload' => ['id' => 9, 'Year_sh' => 1405, 'MonthD' => 1, 'Type' => 3, 'Base' => 100], 'fingerprint' => str_repeat('b', 64)]);
        $this->actingAs($this->employee)->postJson(route('payroll.links.save'), ['legacy_id' => 7])->assertForbidden();
        $this->actingAs($this->manager)->postJson(route('payroll.links.save'), ['legacy_id' => 7])->assertOk()->assertJson(['status' => 'created']);
        $user = User::where('username', 'kpmm_7')->firstOrFail();
        $this->assertSame('inactive', $user->status);
        $this->assertSame('Synthetic Employee', $user->name);
        $this->assertDatabaseHas('payroll_employee_links', ['legacy_employee_id' => 7, 'user_id' => $user->id]);
        $this->assertSame(100, PayrollEntry::firstOrFail()->payload['Base']);
        $this->postJson(route('payroll.links.save'), ['legacy_id' => 7])->assertJson(['status' => 'already_imported']);
        $this->assertSame(1, User::where('username', 'kpmm_7')->count());
    }

    public function test_exact_national_id_reuses_existing_account_without_changing_it(): void
    {
        $role = Role::create(['name' => 'System admin', 'code' => 'SYSTEM_ADMIN', 'is_active' => true, 'is_system' => true]);
        $this->manager->roles()->attach($role);
        $this->employee->profile()->create(['national_id' => '1234567891']);
        LegacyRow::create(['source_table' => 'Employee', 'source_id' => '8', 'legacy_employee_id' => 8,
            'payload' => ['Id_Em' => 8, 'Name' => 'Legacy', 'Last Name' => 'Name', 'Meli' => '1234567891'], 'fingerprint' => str_repeat('c', 64)]);
        $this->actingAs($this->manager)->postJson(route('payroll.links.save'), ['legacy_id' => 8])
            ->assertOk()->assertJson(['status' => 'existing_user']);
        $this->assertDatabaseHas('payroll_employee_links', ['legacy_employee_id' => 8, 'user_id' => $this->employee->id]);
        $this->assertDatabaseMissing('users', ['username' => 'kpmm_8']);
    }

    public function test_workbook_round_trip_and_atomic_import(): void
    {
        $book = app(AttendanceWorkbook::class);
        $path = $book->write([[$this->employee->id, 'Synthetic', '1405/01/01', '08:30', '17:00', '', '', 1]]);
        try {
            $this->assertCount(1, $book->read($path));
            $file = new UploadedFile($path, 'attendance.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
            $this->actingAs($this->manager)->post(route('payroll.attendance.import'), ['file' => $file, 'year' => 1405, 'month' => 1, 'overwrite' => false])->assertSessionHasNoErrors();
            $this->assertDatabaseHas('payroll_entries', ['user_id' => $this->employee->id, 'kind' => 'attendance', 'day' => 1]);
            $this->post(route('payroll.attendance.import'), ['file' => $file, 'year' => 1405, 'month' => 1, 'overwrite' => false])->assertSessionHasErrors('file');
        } finally {
            unlink($path);
        }
    }

    public function test_calendar_and_delegate_membership_are_enforced(): void
    {
        $days = app(PayrollCalendar::class)->days(1405, 1);
        $this->assertCount(31, $days);
        $this->assertSame(0, $days[0]['weekday']); // 1405/01/01 is Saturday.
        $this->assertCount(29, app(PayrollCalendar::class)->days(1405, 12));
        $this->assertFalse(app(PayrollAccess::class)->staff($this->other));
        $unit = DB::table('payroll_settings')->value('department_id');
        DB::table('payroll_settings')->where('id', 1)->update(['delegates' => json_encode([$this->other->id])]);
        $this->assertFalse(app(PayrollAccess::class)->staff($this->other));
        $this->other->departments()->attach($unit);
        $this->assertTrue(app(PayrollAccess::class)->staff($this->other));
    }
}
