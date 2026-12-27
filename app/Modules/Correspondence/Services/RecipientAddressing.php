<?php

declare(strict_types=1);

namespace App\Modules\Correspondence\Services;

use App\Core\ExternalParties\Models\ExternalContact;
use App\Core\ExternalParties\Models\ExternalDepartment;
use App\Core\ExternalParties\Models\ExternalOrganization;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;

final class RecipientAddressing
{
    public static function contactRule(mixed $organizationId, mixed $departmentId): Exists
    {
        $organizationId = is_numeric($organizationId) ? (int) $organizationId : null;
        $departmentId = is_numeric($departmentId) ? (int) $departmentId : null;

        return Rule::exists('external_contacts', 'id')->where(function ($query) use ($organizationId, $departmentId): void {
            $query->where('status', 'active')->where('external_organization_id', $organizationId);
            if ($departmentId !== null) {
                $query->where('external_department_id', $departmentId);
            } else {
                $query->where(function ($scope) use ($organizationId): void {
                    $scope->whereNull('external_department_id')->orWhereIn('id',
                        DB::table('external_organizations')->select('manager_contact_id')->where('id', $organizationId),
                    );
                });
            }
        });
    }

    public static function resolve(
        ?ExternalOrganization $organization,
        ?ExternalDepartment $department,
        ?ExternalContact $contact,
        ?string $fallbackName,
    ): ?array {
        if ($department === null && $contact === null && $organization === null && ! $fallbackName) {
            return null;
        }

        $organizationManager = $department === null ? $organization?->managerContact : null;
        $useOrganization = $department === null && ($contact === null || $contact->id === $organizationManager?->id);
        $manager = $department?->managerContact ?? ($useOrganization ? $organizationManager : null);
        $addressSource = $department ?? ($useOrganization ? $organization : null);
        $addressContact = $contact ?? $manager;

        return [
            'organizational_title_prefix' => $addressSource?->organizational_title_prefix ?? $addressContact?->organizational_title_prefix,
            'position' => $addressSource?->position ?? $addressContact?->position,
            'personal_salutation' => $addressSource?->personal_salutation ?? $addressContact?->personal_salutation,
            'professional_title' => $addressSource?->professional_title ?? $addressContact?->professional_title,
            'name' => $manager?->name ?? $contact?->name ?? $fallbackName,
            'organization_name' => $organization?->name,
            'department_name' => $department?->name,
            'manager_contact_id' => $manager?->id,
        ];
    }
}
