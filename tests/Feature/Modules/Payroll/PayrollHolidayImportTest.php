<?php

namespace Tests\Feature\Modules\Payroll;

use App\Core\Departments\Models\Department;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class PayrollHolidayImportTest extends TestCase
{
    use RefreshDatabase;

    private User $manager;
    private User $employee;

    protected function setUp(): void
    {
        parent::setUp();
        $this->manager = User::factory()->create(['status' => 'active']);
        $this->employee = User::factory()->create(['status' => 'active']);
        $unit = Department::create(['name' => 'Holiday test', 'manager_id' => $this->manager->id, 'is_active' => true]);
        DB::table('payroll_settings')->where('id', 1)->update(['department_id' => $unit->id]);
    }

    private function source(): array
    {
        return ['year' => 1405, 'data' => [
            ['year_sh' => 1405, 'month_sh' => 1, 'day_sh' => 1, 'estimate' => false, 'events' => [
                ['title_fa' => 'نوروز', 'is_holiday' => true], ['title_fa' => 'مناسبت دوم', 'is_holiday' => false],
            ]],
            ['year_sh' => 1405, 'month_sh' => 1, 'day_sh' => 2, 'estimate' => false, 'events' => [['title_fa' => 'تعطیلی', 'is_holiday' => true]]],
            ['year_sh' => 1405, 'month_sh' => 1, 'day_sh' => 3, 'estimate' => true, 'events' => [['title_fa' => 'تخمینی', 'is_holiday' => true]]],
            ['year_sh' => 1405, 'month_sh' => 1, 'day_sh' => 4, 'estimate' => false, 'events' => [['title_fa' => 'مناسبت', 'is_holiday' => false]]],
        ]];
    }

    public function test_preview_and_confirm_preserve_existing_and_skip_estimates(): void
    {
        Http::fake(['www.persian-calendar.com/*' => Http::response($this->source())]);
        DB::table('payroll_holidays')->insert(['year' => 1405, 'month' => 1, 'day' => 2, 'is_active' => false]);
        $this->actingAs($this->employee)->getJson(route('payroll.holidays.preview', ['year' => 1405]))->assertForbidden();
        $this->postJson(route('payroll.holidays.import'), ['year' => 1405, 'fingerprint' => str_repeat('a', 64)])->assertForbidden();
        Http::assertNothingSent();
        $preview = $this->actingAs($this->manager)->getJson(route('payroll.holidays.preview', ['year' => 1405]))
            ->assertOk()->assertJsonCount(3, 'days')->assertJsonPath('days.1.exists', true)->assertJsonPath('days.2.estimate', true);
        $this->assertDatabaseCount('payroll_holidays', 1);
        $this->postJson(route('payroll.holidays.import'), ['year' => 1405, 'fingerprint' => str_repeat('a', 64)])->assertConflict();
        $data = ['year' => 1405, 'fingerprint' => $preview->json('fingerprint')];
        $this->postJson(route('payroll.holidays.import'), $data)->assertOk()->assertJsonPath('count', 1)->assertJsonPath('updated', 1);
        $this->postJson(route('payroll.holidays.import'), $data)->assertOk()->assertJsonPath('count', 0)->assertJsonPath('updated', 0);
        $this->assertDatabaseHas('payroll_holidays', ['year' => 1405, 'month' => 1, 'day' => 1, 'occasion' => 'نوروز، مناسبت دوم']);
        $this->assertDatabaseHas('payroll_holidays', ['year' => 1405, 'month' => 1, 'day' => 2, 'is_active' => false, 'occasion' => 'تعطیلی']);
        $this->assertDatabaseMissing('payroll_holidays', ['year' => 1405, 'day' => 3]);
        $this->assertDatabaseCount('payroll_holidays', 2);
    }

    public function test_invalid_or_unavailable_source_cannot_write(): void
    {
        Http::fake(fn () => throw new ConnectionException('offline'));
        $this->actingAs($this->manager)->getJson(route('payroll.holidays.preview', ['year' => 1404]))->assertStatus(503);
        $this->postJson(route('payroll.holidays.import'), ['year' => 1404, 'fingerprint' => str_repeat('a', 64)])->assertStatus(503);
        $this->assertDatabaseCount('payroll_holidays', 0);
    }

    public function test_holiday_operations_explain_a_missing_occasion_column(): void
    {
        $builder = Schema::getFacadeRoot();
        Schema::swap(new class($builder)
        {
            public function __construct(private $builder) {}

            public function hasColumn($table, $column)
            {
                return $table === 'payroll_holidays' && $column === 'occasion' ? false : $this->builder->hasColumn($table, $column);
            }

            public function __call($method, $arguments)
            {
                return $this->builder->$method(...$arguments);
            }
        });
        Http::fake();
        $this->actingAs($this->manager)->getJson(route('payroll.holidays.preview', ['year' => 1405]))
            ->assertStatus(503)->assertJsonFragment(['message' => 'ساختار مناسبت تعطیلات هنوز به‌روز نشده است. ابتدا به‌روزرسانی پایگاه داده را انجام دهید.']);
        $this->postJson(route('payroll.holidays.import'), ['year' => 1405, 'fingerprint' => str_repeat('a', 64)])
            ->assertStatus(503);
        $this->postJson(route('payroll.holidays.save'), ['year' => 1405, 'month' => 1, 'day' => 1, 'is_active' => true, 'occasion' => 'نوروز'])
            ->assertUnprocessable()->assertJsonValidationErrors('occasion');
        Http::assertNothingSent();
        $this->assertDatabaseCount('payroll_holidays', 0);
    }

    public function test_offline_snapshot_import_is_idempotent_and_preserves_disabled_dates(): void
    {
        Http::fake(fn () => throw new ConnectionException('offline'));
        DB::table('payroll_holidays')->insert(['year' => 1405, 'month' => 1, 'day' => 1, 'is_active' => false]);
        $preview = $this->actingAs($this->manager)->getJson(route('payroll.holidays.preview', ['year' => 1405]))
            ->assertOk()->assertJsonPath('offline', true)->assertJsonPath('days.0.exists', true);
        $payload = ['year' => 1405, 'fingerprint' => $preview->json('fingerprint')];
        $this->postJson(route('payroll.holidays.import'), $payload)->assertOk()->assertJsonPath('count', 25)->assertJsonPath('updated', 1);
        $this->postJson(route('payroll.holidays.import'), $payload)->assertOk()->assertJsonPath('count', 0)->assertJsonPath('updated', 0);
        $this->assertDatabaseCount('payroll_holidays', 26);
        $this->assertDatabaseHas('payroll_holidays', ['year' => 1405, 'month' => 1, 'day' => 1, 'is_active' => false]);
    }

    public function test_existing_different_occasion_is_replaced_and_preview_shows_the_change(): void
    {
        Http::fake(['www.persian-calendar.com/*' => Http::response($this->source())]);
        DB::table('payroll_holidays')->insert(['year' => 1405, 'month' => 1, 'day' => 1, 'is_active' => false, 'occasion' => 'عنوان قبلی']);
        $preview = $this->actingAs($this->manager)->getJson(route('payroll.holidays.preview', ['year' => 1405]))
            ->assertOk()->assertJsonPath('days.0.current_occasion', 'عنوان قبلی')->assertJsonPath('days.0.occasion_changed', true);
        $this->postJson(route('payroll.holidays.import'), ['year' => 1405, 'fingerprint' => $preview->json('fingerprint')])
            ->assertOk()->assertJsonPath('updated', 1);
        $this->assertDatabaseHas('payroll_holidays', ['year' => 1405, 'month' => 1, 'day' => 1, 'is_active' => false, 'occasion' => 'نوروز، مناسبت دوم']);
        $this->post(route('payroll.holidays.save'), ['year' => 1405, 'month' => 1, 'day' => 1, 'is_active' => true])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('payroll_holidays', ['year' => 1405, 'month' => 1, 'day' => 1, 'is_active' => true, 'occasion' => 'نوروز، مناسبت دوم']);
    }
}
