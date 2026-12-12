<?php

namespace Tests\Feature\Modules\Operations;

use App\Core\Departments\Models\Department;
use App\Core\ExternalParties\Models\ExternalOrganization;
use App\Models\User;
use App\Modules\Operations\Models\AssetCategory;
use App\Modules\Operations\Models\OperationsSetting;
use App\Modules\Operations\Services\AssetService;
use App\Modules\Operations\Services\ChatService;
use App\Modules\Operations\Services\ProcurementService;
use App\Modules\Operations\Services\RequestService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Tests\TestCase;

class OperationsBrowserTest extends TestCase
{
    use RefreshDatabase;

    public function test_procurement_asset_and_chat_pages_render_synthetic_fixtures(): void
    {
        Notification::fake();
        $dir = getenv('OFFICE_OPERATIONS_UI_DIR');
        $origin = getenv('OFFICE_OPERATIONS_UI_ORIGIN');
        if ($origin) {
            URL::forceRootUrl($origin);
        }
        $manager = User::factory()->create(['status' => 'active', 'name' => 'علی رضایی']);
        $employee = User::factory()->create(['status' => 'active', 'name' => 'مریم احمدی']);
        $approver = User::factory()->create(['status' => 'active', 'name' => 'محمد صادقی']);
        $unit = Department::create(['name' => 'واحد منابع و پشتیبانی', 'is_active' => true, 'manager_id' => $manager->id]);
        $employee->departments()->attach($unit->id);
        $setting = OperationsSetting::find(1);
        $c = $setting->configuration;
        foreach (['procurement', 'assets'] as $domain) {
            $c[$domain] = ['department_id' => $unit->id, 'delegates' => []];
        }
        $c['approval_policies']['purchase'] = [['type' => 'user', 'id' => $approver->id]];
        $setting->update(['configuration' => $c]);
        $rs = app(RequestService::class);
        $request = $rs->save($employee, ['kind' => 'purchase', 'title' => 'تأمین تجهیزات اداری واحد طراحی', 'department_id' => $unit->id, 'payload' => ['currency' => 'IRR', 'items' => [['name' => 'رایانهٔ اداری', 'quantity' => '2', 'unit_price' => '350000000']]]]);
        $rs->submit($employee, $request, 1);
        $rs->decide($approver, $request->fresh(), 2, 'approve', null);
        $ps = app(ProcurementService::class);
        $case = $ps->create($manager, ['request_id' => $request->id, 'description' => 'بررسی قیمت و شرایط تحویل تأمین‌کنندگان']);
        $supplier = ExternalOrganization::create(['name' => 'شرکت تأمین تجهیزات نمونه', 'status' => 'active']);
        $ps->quote($manager, $case, ['case_revision' => 1, 'external_organization_id' => $supplier->id, 'reference' => 'پیشنهاد ۱۴۰۵/۱', 'currency' => 'IRR', 'lines' => [['name' => 'رایانهٔ اداری', 'quantity' => '2', 'unit_price' => '340000000', 'discount_bps' => 200, 'tax_bps' => 1000]], 'valid_until' => now('Asia/Tehran')->addWeek()->toDateString(), 'delivery_days' => 7, 'terms' => 'پرداخت پس از تحویل و تأیید واحد درخواست‌کننده']);
        $category = AssetCategory::create(['name' => 'تجهیزات فناوری اطلاعات']);
        $asset = app(AssetService::class)->save($manager, ['code' => 'IT-001', 'name' => 'رایانهٔ واحد طراحی و مهندسی', 'category_id' => $category->id, 'serial_number' => 'DEMO-12345', 'purchased_on' => now()->subMonth()->toDateString(), 'next_service_on' => now()->addMonth()->toDateString()]);
        $chat = app(ChatService::class)->create($manager, ['kind' => 'group', 'title' => 'هماهنگی برنامهٔ واحد طراحی', 'members' => [$employee->id]]);
        app(ChatService::class)->send($employee, $chat, 'سلام، برنامهٔ جلسه و پیگیری درخواست تجهیزات در این گروه هماهنگ می‌شود.', (string) Str::uuid());
        $this->actingAs($manager);
        foreach (['operations-procurement' => route('operations.procurement.index'), 'operations-procurement-show' => route('operations.procurement.show', $case), 'operations-assets' => route('operations.assets.index'), 'operations-asset-form' => route('operations.assets.create'), 'operations-asset' => route('operations.assets.show', $asset), 'operations-asset-categories' => route('operations.assets.categories'), 'operations-chat' => route('operations.chat.index'), 'operations-chat-show' => route('operations.chat.show', $chat)] as $name => $url) {
            $response = $this->get($url)->assertOk();
            if ($dir) {
                file_put_contents($dir.'/'.$name.'.html', $response->getContent());
            }
        }
    }
}
