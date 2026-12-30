<?php

namespace Tests\Feature\Modules\Payroll;

use App\Core\Departments\Models\Department;
use App\Models\User;
use App\Modules\Payroll\Services\PayrollWriter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class MonthlyAttendancePrintTest extends TestCase
{
    use RefreshDatabase;

    public function test_roster_and_print_use_only_recorded_days_in_the_selected_month(): void
    {
        $this->withoutVite();
        $manager = User::factory()->create(['status' => 'active']);
        $recorded = User::factory()->create(['status' => 'active']);
        $otherMonth = User::factory()->create(['status' => 'active']);
        $empty = User::factory()->create(['status' => 'active']);
        $unit = Department::create(['name' => 'Payroll print', 'manager_id' => $manager->id, 'is_active' => true]);
        foreach ([$recorded, $otherMonth, $empty] as $user) {
            $user->departments()->attach($unit->id);
        }
        DB::table('payroll_settings')->where('id', 1)->update(['department_id' => $unit->id]);
        $writer = app(PayrollWriter::class);
        $writer->save($manager, $recorded, 1405, 1, 2, 'attendance', ['Enter' => '08:30', 'Left' => '17:00', 'Leave' => '01:00'], 0);
        $writer->save($manager, $otherMonth, 1405, 2, 1, 'attendance', ['Enter' => '*'], 0);
        $writer->save($manager, $empty, 1405, 1, 1, 'attendance', ['Enter' => null, 'Left' => null, 'Lunch' => 0], 0);
        $recorded->update(['status' => 'inactive']);

        $period = ['year' => 1405, 'month' => 1];
        $this->actingAs($manager)->get(route('payroll.index', $period + ['mode' => 'attendance', 'user_id' => $recorded->id]))
            ->assertInertia(fn (Assert $page) => $page->has('people', 1)->where('people.0.id', $recorded->id)
                ->where('attendanceReadOnly', true)->has('availablePeople', 2));
        $this->get(route('payroll.attendance.print', $period))->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertInertia(fn (Assert $page) => $page->component('Payroll/AttendancePrint')
                ->has('people', 1)->where('people.0.id', $recorded->id)
                ->missing('people.0.days')->has('days', 31));
        $this->get(route('payroll.attendance.print', ['year' => 1405, 'month' => 2]))
            ->assertInertia(fn (Assert $page) => $page->has('people', 1)->where('people.0.id', $otherMonth->id));
        $this->get(route('payroll.attendance.print', ['year' => 1405, 'month' => 3]))
            ->assertInertia(fn (Assert $page) => $page->has('people', 0));
        $this->actingAs($otherMonth)->get(route('payroll.attendance.print', $period))->assertForbidden();
    }

    public function test_monthly_workdays_in_salary_are_included_before_daily_entry(): void
    {
        $this->withoutVite();
        $manager = User::factory()->create(['status' => 'active']);
        $employee = User::factory()->create(['status' => 'active']);
        $other = User::factory()->create(['status' => 'active']);
        $unit = Department::create(['name' => 'Monthly workdays', 'manager_id' => $manager->id, 'is_active' => true]);
        $employee->departments()->attach($unit->id);
        $other->departments()->attach($unit->id);
        DB::table('payroll_settings')->where('id', 1)->update(['department_id' => $unit->id]);
        $writer = app(PayrollWriter::class);
        $writer->save($manager, $employee, 1405, 10, 0, 'salary', ['Karkard' => 22], 0);
        $writer->save($manager, $other, 1405, 9, 0, 'salary', ['Karkard' => 20], 0);

        $period = ['year' => 1405, 'month' => 10];
        $this->actingAs($manager)->get(route('payroll.index', $period + ['mode' => 'attendance', 'user_id' => $employee->id]))
            ->assertInertia(fn (Assert $page) => $page->has('people', 1)->where('people.0.id', $employee->id)
                ->where('attendanceReadOnly', false));
        $this->get(route('payroll.attendance.print', $period))
            ->assertInertia(fn (Assert $page) => $page->has('people', 1)->where('people.0.id', $employee->id));
    }
}
