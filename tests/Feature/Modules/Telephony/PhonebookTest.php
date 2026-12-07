<?php

namespace Tests\Feature\Modules\Telephony;

use App\Core\Departments\Models\Department;
use App\Core\ExternalParties\Models\ExternalContact;
use App\Core\ExternalParties\Models\ExternalOrganization;
use App\Core\ExternalParties\Services\ExternalPartyService;
use App\Core\ExternalParties\Services\PhoneIdentityService;
use App\Core\Settings\Services\OrganizationDepartmentRoleService;
use App\Core\Settings\Services\SystemSettingsService;
use App\Models\User;
use App\Modules\Telephony\Providers\TelephonyServiceProvider;
use App\Core\ExternalParties\Services\PhonebookAccessService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Core\Concerns\InteractsWithPermissions;
use Tests\TestCase;

class PhonebookTest extends TestCase
{
    use RefreshDatabase, InteractsWithPermissions;

    protected function setUp(): void
    {
        parent::setUp();
        config(['telephony.enabled' => true]);
        $this->app->register(TelephonyServiceProvider::class);
        $this->app['router']->getRoutes()->refreshNameLookups();
    }

    private function user(): User { return User::factory()->create(['status' => 'active']); }

    private function unit(User $manager): Department
    {
        $unit = Department::query()->create(['name' => 'واحد مسئول', 'manager_id' => $manager->id, 'is_active' => true]);
        app(SystemSettingsService::class)->set([OrganizationDepartmentRoleService::settingKey(OrganizationDepartmentRoleService::PHONEBOOK) => (string) $unit->id]);

        return $unit;
    }

    private function data(array $changes = []): array
    {
        return array_replace(['name' => 'مخاطب مستقل', 'phone' => '02122223333', 'mobile' => null, 'external_organization_id' => null, 'external_department_id' => null, 'status' => 'active', 'custom_fields' => []], $changes);
    }

    public function test_only_manager_and_explicit_active_member_can_manage_and_revocation_is_immediate(): void
    {
        $manager = $this->user(); $unit = $this->unit($manager);
        $member = $this->user(); $other = $this->user();
        $unit->members()->attach($member);
        $this->actingAs($member)->get(route('telephony.phonebook.index'))->assertForbidden();
        $this->actingAs($manager)->get(route('telephony.phonebook.index'))->assertOk()->assertInertia(fn (Assert $page) => $page->where('responsibility.canAssign', true));
        $this->put(route('telephony.phonebook.assign'), ['user_id' => $other->id])->assertSessionHasErrors('user_id');
        $this->put(route('telephony.phonebook.assign'), ['user_id' => $member->id])->assertSessionHas('success');
        $this->actingAs($member)->get(route('telephony.phonebook.index'))->assertOk()->assertInertia(fn (Assert $page) => $page->where('responsibility.canAssign', false)->has('responsibility.members', 0));
        $this->put(route('telephony.phonebook.assign'), ['user_id' => null])->assertForbidden();
        $this->post(route('telephony.phonebook.store'), $this->data())->assertSessionHas('success');
        $unit->members()->detach($member);
        $this->get(route('telephony.phonebook.index'))->assertForbidden();
        $unit->members()->attach($member);
        $unit->update(['is_active' => false]);
        $this->get(route('telephony.phonebook.index'))->assertForbidden();
    }

    public function test_changing_designated_unit_does_not_inherit_the_previous_delegate(): void
    {
        $manager = $this->user(); $unit = $this->unit($manager); $member = $this->user(); $unit->members()->attach($member);
        $this->actingAs($manager)->put(route('telephony.phonebook.assign'), ['user_id' => $member->id])->assertSessionHas('success');
        $newUnit = $this->unit($this->user()); $newUnit->members()->attach($member);
        $this->assertFalse(app(PhonebookAccessService::class)->mayManage($member));
    }

    public function test_independent_contact_uses_shared_lookup_and_preserves_non_phonebook_data(): void
    {
        $admin = $this->user(); $this->grantPermissions($admin, ['settings.manage']);
        $this->actingAs($admin)->get(route('telephony.phonebook.create'))->assertOk();
        $this->post(route('telephony.phonebook.store'), $this->data())->assertSessionHas('success');
        $contact = ExternalContact::query()->firstOrFail();
        $this->assertNull($contact->external_organization_id);
        $this->assertSame($contact->id, app(PhoneIdentityService::class)->findUnique('982122223333')['id']);
        $this->assertCount(0, app(ExternalPartyService::class)->contacts());
        $contact->update(['notes' => 'Private organization notes']);
        $this->get(route('telephony.phonebook.edit', $contact))->assertOk()->assertInertia(fn (Assert $page) => $page->missing('contact.notes')->has('customFields'));
        $this->put(route('telephony.phonebook.update', $contact), $this->data(['name' => 'نام اصلاح‌شده']))->assertSessionHas('success');
        $this->assertSame('Private organization notes', $contact->fresh()->notes);
        $this->put(route('telephony.phonebook.update', $contact), $this->data(['status' => 'inactive']))->assertSessionHas('success');
        $this->assertNull(app(PhoneIdentityService::class)->findUnique('02122223333'));
        $this->get(route('telephony.phonebook.index', ['status' => 'inactive']))->assertOk()->assertInertia(fn (Assert $page) => $page->where('contacts.total', 1));
    }

    public function test_contact_validation_keeps_units_with_their_organization_and_requires_a_phone(): void
    {
        $manager = $this->user(); $this->unit($manager); $this->actingAs($manager);
        $this->post(route('telephony.phonebook.store'), $this->data(['phone' => null]))->assertSessionHasErrors(['phone', 'mobile']);
        $this->post(route('telephony.phonebook.store'), $this->data(['phone' => '123;ATZ']))->assertSessionHasErrors('phone');
        $organization = ExternalOrganization::query()->create(['name' => 'شرکت', 'status' => 'active']);
        $department = \App\Core\ExternalParties\Models\ExternalDepartment::query()->create(['external_organization_id' => $organization->id, 'name' => 'مالی', 'status' => 'active']);
        $this->post(route('telephony.phonebook.store'), $this->data(['external_department_id' => $department->id]))->assertSessionHasErrors('external_department_id');
        $this->post(route('telephony.phonebook.store'), $this->data(['external_organization_id' => $organization->id, 'external_department_id' => $department->id]))->assertSessionHas('success');
        $contact = ExternalContact::query()->firstOrFail(); $contact->update(['is_default' => true]);
        $this->put(route('telephony.phonebook.update', $contact), $this->data())->assertSessionHasErrors('external_organization_id');
        $this->assertSame($organization->id, (int) $contact->fresh()->external_organization_id);
    }

    public function test_external_organization_contact_routes_cannot_bypass_configured_phonebook_ownership(): void
    {
        $this->unit($this->user());
        $outsider = $this->user();
        $this->grantPermissions($outsider, ['external_parties.view', 'external_parties.create', 'external_parties.edit', 'external_parties.delete']);
        $organization = ExternalOrganization::query()->create(['name' => 'شرکت', 'status' => 'active']);
        $contact = ExternalContact::query()->create(['external_organization_id' => $organization->id, 'name' => 'Contact', 'status' => 'active']);
        $data = $this->data(['external_organization_id' => $organization->id]);
        $this->actingAs($outsider)->post(route('external-parties.contacts.store'), $data)->assertForbidden();
        $this->put(route('external-parties.contacts.update', $contact), $data)->assertForbidden();
        $this->delete(route('external-parties.contacts.destroy', $contact))->assertForbidden();
        $this->get(route('external-parties.index'))->assertOk()->assertInertia(fn (Assert $page) => $page->where('canCreateContacts', false)->where('canEditContacts', false)->where('canDeleteContacts', false));
        $this->assertDatabaseHas('external_contacts', ['id' => $contact->id, 'name' => 'Contact']);
    }

    public function test_nullable_organization_rollback_refuses_to_delete_independent_contacts(): void
    {
        $migration = require database_path('migrations/2026_12_07_090000_allow_independent_phonebook_contacts.php');
        $contact = ExternalContact::query()->create(['name' => 'Independent', 'status' => 'active']);
        try { $migration->down(); $this->fail('Rollback must preserve independent contacts'); }
        catch (\RuntimeException $exception) { $this->assertStringContainsString('No contacts were deleted', $exception->getMessage()); }
        $this->assertDatabaseHas('external_contacts', ['id' => $contact->id, 'external_organization_id' => null]);
        $organization = ExternalOrganization::query()->create(['name' => 'Organization', 'status' => 'active']);
        $contact->update(['external_organization_id' => $organization->id]);
        $migration->down(); $migration->up();
        $this->assertDatabaseHas('external_contacts', ['id' => $contact->id, 'external_organization_id' => $organization->id]);
    }
}
