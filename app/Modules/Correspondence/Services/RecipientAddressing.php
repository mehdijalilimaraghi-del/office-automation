<?php

declare(strict_types=1);

namespace App\Modules\Correspondence\Services;

use App\Core\ExternalParties\Models\ExternalContact;
use App\Core\ExternalParties\Models\ExternalDepartment;
use App\Core\ExternalParties\Models\ExternalOrganization;

final class RecipientAddressing
{
    public static function resolve(
        ?ExternalOrganization $organization,
        ?ExternalDepartment $department,
        ?ExternalContact $contact,
        ?string $fallbackName,
    ): ?array {
        if ($department === null && $contact === null && $organization === null && ! $fallbackName) {
            return null;
        }

        $manager = $department?->managerContact;

        return [
            'organizational_title_prefix' => $department?->organizational_title_prefix ?? $contact?->organizational_title_prefix,
            'position' => $department?->position ?? $contact?->position,
            'personal_salutation' => $department?->personal_salutation ?? $contact?->personal_salutation,
            'professional_title' => $department?->professional_title ?? $contact?->professional_title,
            'name' => $manager?->name ?? $contact?->name ?? $fallbackName,
            'organization_name' => $organization?->name,
            'department_name' => $department?->name,
            'manager_contact_id' => $manager?->id,
        ];
    }
}
