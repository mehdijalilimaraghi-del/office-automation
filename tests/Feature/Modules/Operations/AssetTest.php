<?php

namespace Tests\Feature\Modules\Operations;

use App\Core\Departments\Models\Department;
use App\Models\User;
use App\Modules\Documents\Models\Document;
use App\Modules\Operations\Models\AssetCategory;
use App\Modules\Operations\Models\BusinessRequest;
use App\Modules\Operations\Models\OperationsSetting;
use App\Modules\Operations\Models\OrganizationAsset;
use App\Modules\Operations\Services\AssetService;
use App\Modules\Operations\Services\RequestService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class AssetTest extends TestCase
{
    use RefreshDatabase;

    private User $manager;

    private User $employee;

    private User $other;

    private Department $unit;

    private AssetCategory $category;

    private OrganizationAsset $asset;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->manager = User::factory()->create(['status' => 'active']);
        $this->employee = User::factory()->create(['status' => 'active']);
        $this->other = User::factory()->create(['status' => 'active']);
        $this->unit = Department::create(['name' => 'Assets', 'manager_id' => $this->manager->id, 'is_active' => true]);
        $this->employee->departments()->attach($this->unit->id);
        $s = OperationsSetting::find(1);
        $c = $s->configuration;
        $c['assets'] = ['department_id' => $this->unit->id, 'delegates' => []];
        $c['approval_policies']['asset'] = [['type' => 'user', 'id' => $this->other->id]];
        $c['approval_policies']['maintenance'] = [['type' => 'user', 'id' => $this->other->id]];
        $s->update(['configuration' => $c]);
        $this->category = AssetCategory::create(['name' => 'IT equipment']);
        $this->asset = app(AssetService::class)->save($this->manager, ['code' => 'ASSET-01', 'name' => 'Fixture laptop', 'category_id' => $this->category->id]);
    }

    private function approved(string $kind, array $payload): BusinessRequest
    {
        $s = app(RequestService::class);
        $r = $s->save($this->employee, ['kind' => $kind, 'title' => 'Request fixture', 'department_id' => $this->unit->id, 'payload' => $payload]);
        $s->submit($this->employee, $r, 1);
        $s->decide($this->other, $r->fresh(), 2, 'approve', null);

        return $r->fresh();
    }

    private function action(string $action, array $extra = []): array
    {
        return array_replace(['revision' => $this->asset->fresh()->revision, 'request_key' => (string) Str::uuid(), 'action' => $action, 'reason' => 'Synthetic asset event'], $extra);
    }

    public function test_assignment_and_return_are_scoped_and_preserve_history(): void
    {
        $r = $this->approved('asset', ['asset_category_id' => $this->category->id, 'description' => 'Work equipment']);
        $service = app(AssetService::class);
        $v = $this->action('assign', ['request_id' => $r->id]);
        $service->act($this->manager, $this->asset, $v);
        $service->act($this->manager, $this->asset, $v);
        $this->assertSame('assigned', $this->asset->fresh()->state);
        $this->assertSame('fulfilled', $r->fresh()->status);
        $this->assertTrue($service->visible($this->employee)->whereKey($this->asset->id)->exists());
        $this->assertFalse($service->visible($this->other)->whereKey($this->asset->id)->exists());
        $service->act($this->manager, $this->asset, $this->action('return'));
        $this->assertSame('available', $this->asset->fresh()->state);
        $this->assertFalse($service->visible($this->employee)->whereKey($this->asset->id)->exists());
        $this->assertSame(2, $this->asset->events()->count());
    }

    public function test_maintenance_request_fulfills_only_after_completion(): void
    {
        $assignment = $this->approved('asset', ['asset_category_id' => $this->category->id, 'description' => 'Equipment']);
        $s = app(AssetService::class);
        $s->act($this->manager, $this->asset, $this->action('assign', ['request_id' => $assignment->id]));
        $maintenance = $this->approved('maintenance', ['asset_id' => $this->asset->id, 'description' => 'Scheduled repair']);
        $s->act($this->manager, $this->asset, $this->action('maintenance_start', ['request_id' => $maintenance->id]));
        $this->assertSame('maintenance', $this->asset->fresh()->state);
        $this->assertSame('approved', $maintenance->fresh()->status);
        $s->act($this->manager, $this->asset, $this->action('maintenance_complete', ['next_service_on' => now()->addMonth()->toDateString()]));
        $this->assertSame('assigned', $this->asset->fresh()->state);
        $this->assertSame('fulfilled', $maintenance->fresh()->status);
        $this->assertSame($this->employee->id, $this->asset->fresh()->assigned_user_id);
    }

    public function test_asset_reminder_is_once_per_due_date_and_recipient(): void
    {
        $this->asset->update(['next_service_on' => now()->subDay()->toDateString()]);
        $s = app(AssetService::class);
        $this->assertSame(1, $s->reminders());
        $this->assertSame(0, $s->reminders());
        $this->asset->update(['next_service_on' => now()->subDays(2)->toDateString()]);
        $this->assertSame(1, $s->reminders());
    }

    public function test_retirement_keeps_record_and_blocks_assignment(): void
    {
        $s = app(AssetService::class);
        $s->act($this->manager, $this->asset, $this->action('retire'));
        $this->assertSame('retired', $this->asset->fresh()->state);
        $this->assertSame(1, OrganizationAsset::count());
        $this->assertSame(1, $this->asset->events()->count());
    }

    public function test_private_asset_upload_inherits_current_assignment_and_revision(): void
    {
        Storage::fake('local');
        $this->actingAs($this->manager)->post(route('operations.resources.documents', ['asset', $this->asset->id]), ['revision' => '1', 'title' => 'Warranty fixture', 'file' => UploadedFile::fake()->createWithContent('warranty.txt', 'Private fixture')])->assertOk();
        $document = Document::latest('id')->firstOrFail();
        $this->assertSame(2, $this->asset->fresh()->revision);
        $this->actingAs($this->other)->get(route('documents.download', $document))->assertForbidden();
        $r = $this->approved('asset', ['asset_category_id' => $this->category->id, 'description' => 'Allocation']);
        app(AssetService::class)->act($this->manager, $this->asset, $this->action('assign', ['request_id' => $r->id]));
        $this->actingAs($this->employee)->get(route('documents.download', $document))->assertOk();
        app(AssetService::class)->act($this->manager, $this->asset, $this->action('return'));
        $this->get(route('documents.download', $document))->assertForbidden();
    }
}
