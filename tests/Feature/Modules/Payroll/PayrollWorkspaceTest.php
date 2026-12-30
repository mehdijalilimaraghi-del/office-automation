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
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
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

    public function test_attendance_workspace_provides_configured_shift_and_holidays_to_staff(): void
    {
        DB::table('payroll_settings')->where('id', 1)->update(['shift_start' => 510, 'shift_end' => 1020, 'lunch_minutes' => 30]);
        DB::table('payroll_holidays')->insert(['year' => 1405, 'month' => 1, 'day' => 2, 'is_active' => true]);

        $this->actingAs($this->manager)->get(route('payroll.index', [
            'year' => 1405, 'month' => 1, 'mode' => 'attendance', 'user_id' => $this->employee->id,
        ]))->assertInertia(fn (Assert $page) => $page->component('Payroll/Workspace')
            ->where('shift.start', 510)->where('shift.end', 1020)
            ->where('days.0.holiday', false)->where('days.1.holiday', true));
    }

    public function test_thursday_schedule_controls_fill_data_and_overtime_without_offsetting_shortfall(): void
    {
        DB::table('payroll_settings')->where('id', 1)->update([
            'shift_start' => 510, 'shift_end' => 1020, 'lunch_minutes' => 0, 'workweek_days' => 5,
            'thursday_start' => 540, 'thursday_end' => 780, 'thursday_lunch' => 0,
        ]);
        $writer = app(PayrollWriter::class);
        $writer->save($this->manager, $this->employee, 1405, 1, 1, 'attendance', ['Enter' => '09:00', 'Left' => '16:00'], 0);
        $writer->save($this->manager, $this->employee, 1405, 1, 6, 'attendance', ['Enter' => '09:00', 'Left' => '13:00'], 0);
        $this->actingAs($this->manager)->get(route('payroll.index', ['year' => 1405, 'month' => 1, 'user_id' => $this->employee->id]))
            ->assertInertia(fn (Assert $page) => $page->where('workweek', 5)->where('thursdayShift.start', 540)->where('thursdayShift.end', 780));
        $period = ['user_id' => $this->employee->id, 'year' => 1405, 'month' => 1];
        $this->post(route('payroll.attendance.save'), $period + ['revision' => 0, 'rows' => [], 'preview' => ['OverTime' => 240, 'UnderTime' => 90, 'Leave' => 0, 'Mission' => 0]])->assertSessionHasNoErrors();
        $summary = PayrollEntry::where('user_id', $this->employee->id)->where('kind', 'summary')->firstOrFail();
        $this->assertSame(240, $summary->payload['OverTime']);
        $this->assertSame(90, $summary->payload['UnderTime']);

        DB::table('payroll_settings')->where('id', 1)->update(['workweek_days' => 6]);
        $this->post(route('payroll.attendance.save'), $period + ['revision' => 1, 'rows' => [], 'preview' => ['OverTime' => 0, 'UnderTime' => 90, 'Leave' => 0, 'Mission' => 0]])->assertSessionHasNoErrors();
        $summary->refresh();
        $this->assertSame(0, $summary->payload['OverTime']);
        $this->assertSame(90, $summary->payload['UnderTime']);

        DB::table('payroll_holidays')->insert(['year' => 1405, 'month' => 1, 'day' => 6, 'is_active' => true]);
        $this->post(route('payroll.attendance.save'), $period + ['revision' => 2, 'rows' => [], 'preview' => ['OverTime' => 240, 'UnderTime' => 90, 'Leave' => 0, 'Mission' => 0]])->assertSessionHasNoErrors();
        $summary->refresh();
        $this->assertSame(240, $summary->payload['OverTime']);
        $this->assertSame(90, $summary->payload['UnderTime']);
    }

    public function test_attendance_and_summary_commit_together_only_for_matching_preview(): void
    {
        DB::table('payroll_settings')->update(['workweek_days' => 5, 'shift_start' => 480, 'shift_end' => 960, 'lunch_minutes' => 0]);
        $data = ['user_id' => $this->employee->id, 'year' => 1405, 'month' => 1, 'revision' => 0,
            'preview' => ['OverTime' => 0, 'UnderTime' => 0, 'Leave' => 0, 'Mission' => 0],
            'rows' => [['day' => 1, 'revision' => 0, 'payload' => ['Enter' => '08:00', 'Left' => '17:00', 'Lunch' => 0]]]];
        $this->actingAs($this->employee)->post(route('payroll.attendance.save'), $data)->assertForbidden();
        $this->actingAs($this->manager)->post(route('payroll.attendance.save'), $data)->assertSessionHasErrors('rows');
        $this->assertDatabaseCount('payroll_entries', 0);
        $data['preview']['OverTime'] = 60;
        $this->post(route('payroll.attendance.save'), $data)->assertSessionHasNoErrors();
        $this->assertDatabaseCount('payroll_entries', 2);
        $this->assertSame(60, PayrollEntry::where('kind', 'summary')->firstOrFail()->payload['OverTime']);
    }

    public function test_six_day_settings_require_a_valid_thursday_shift(): void
    {
        $settings = ['revision' => 1, 'department_id' => DB::table('payroll_settings')->value('department_id'), 'delegates' => [],
            'shift_start' => 510, 'shift_end' => 1020, 'lunch_minutes' => 30, 'workweek_days' => 6,
            'thursday_start' => 540, 'thursday_end' => 780, 'thursday_lunch' => 15];
        $this->actingAs($this->manager)->put(route('payroll.settings.save'), array_merge($settings, ['thursday_end' => 500]))
            ->assertSessionHasErrors('thursday_start');
        $this->put(route('payroll.settings.save'), $settings)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('payroll_settings', ['workweek_days' => 6, 'thursday_start' => 540, 'thursday_end' => 780, 'thursday_lunch' => 15]);
        $this->actingAs($this->other)->put(route('payroll.settings.save'), $settings)->assertForbidden();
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

    public function test_annual_salary_is_atomic_and_requires_payroll_access(): void
    {
        $payload = array_fill_keys(['Base', 'Saati', 'Maskan', 'Bon', 'RoundTrip', 'Marriage', 'Children', 'Sanavat', 'Reward', 'BimeTakmili', 'BimeDastmozd', 'BimeMazaya', 'Karkard', 'KarkardBime'], 100);
        $payload['Type'] = 3;
        $data = ['user_id' => $this->employee->id, 'year' => 1405, 'rows' => [
            ['month' => 7, 'revision' => 0, 'payload' => $payload], ['month' => 8, 'revision' => 0, 'payload' => $payload],
        ]];
        $this->actingAs($this->employee)->post(route('payroll.salary.year.save'), $data)->assertForbidden();
        Payslip::create(['user_id' => $this->employee->id, 'year' => 1405, 'month' => 8, 'snapshot' => ['net' => 123], 'published_by' => $this->manager->id]);
        $this->actingAs($this->manager)->post(route('payroll.salary.year.save'), $data)->assertSessionHasErrors('period');
        $this->assertDatabaseCount('payroll_entries', 0);
        $data['rows'] = [$data['rows'][0]];
        $this->post(route('payroll.salary.year.save'), $data)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('payroll_entries', ['user_id' => $this->employee->id, 'month' => 7, 'kind' => 'salary']);
    }

    public function test_manager_saves_calculates_and_publishes_an_immutable_private_slip(): void
    {
        $this->employee->profile()->create(['first_name' => 'مینا', 'last_name' => 'آزمایشی',
            'employee_code' => '102', 'national_id' => '1234567890']);
        $writer = app(PayrollWriter::class);
        $writer->save($this->manager, $this->employee, 1405, 1, 0, 'salary',
            ['Type' => 4, 'Base' => 100000, 'Karkard' => 30, 'BimeDastmozd' => 0], 0);
        $writer->save($this->manager, $this->employee, 1405, 1, 0, 'summary',
            ['OverTime' => 0, 'UnderTime' => 0, 'Mission' => 0, 'Leave' => 0], 0);
        DB::table('payroll_tax_brackets')->insert(['year' => 1405, 'level' => 1, 'lower_amount' => 0, 'upper_amount' => null, 'percent' => 0, 'previous_tax' => 0]);
        $slip = $writer->publish($this->manager, $this->employee, 1405, 1);
        $this->assertSame(3000000, $slip->snapshot['net']);
        $this->assertSame('102', $slip->snapshot['print_details']['employee_code']);
        $this->assertSame(3 + 28, $slip->snapshot['print_details']['month_days']);
        $this->assertSame(4, $slip->snapshot['print_details']['salary_type']);
        $this->employee->profile()->update(['employee_code' => '103']);
        $this->assertSame('102', $slip->fresh()->snapshot['print_details']['employee_code']);
        $this->assertStringNotContainsString('3000000', DB::table('payroll_payslips')->value('snapshot'));
        $this->actingAs($this->employee)->get(route('payroll.slip', $slip))->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private');
        Storage::fake('local');
        Storage::disk('local')->put('organization/logo/test.png', 'test-logo');
        app(\App\Core\Settings\Services\SystemSettingsService::class)->set([
            'organization.name' => 'شرکت آزمایشی', 'organization.logo.path' => 'organization/logo/test.png',
        ]);
        $this->get(route('payroll.slip', $slip))->assertInertia(fn (Assert $page) => $page
            ->where('slip.organization', 'شرکت آزمایشی')
            ->where('slip.logo_url', route('payroll.slip.logo', $slip, false)));
        $this->get(route('payroll.slip.logo', $slip))->assertOk();
        $this->actingAs($this->other)->get(route('payroll.slip.logo', $slip))->assertNotFound();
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
