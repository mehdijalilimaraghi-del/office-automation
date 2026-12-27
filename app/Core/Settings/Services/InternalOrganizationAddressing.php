<?php

declare(strict_types=1);

namespace App\Core\Settings\Services;

use App\Models\User;
use Illuminate\Validation\ValidationException;

final class InternalOrganizationAddressing
{
    public const KEYS = [
        'organization.name' => null,
        'organization.manager_user_id' => null,
        'organization.organizational_title_prefix' => null,
        'organization.position' => null,
        'organization.personal_salutation' => null,
        'organization.professional_title' => null,
    ];

    public function __construct(private readonly SystemSettingsService $settings) {}

    public function options(): array
    {
        $values = $this->settings->get(self::KEYS);
        $manager = filled($values['organization.manager_user_id'])
            ? User::query()->where('status', 'active')->find($values['organization.manager_user_id'], ['id', 'name'])
            : null;

        return [
            'name' => $values['organization.name'],
            'manager' => $manager ? ['id' => $manager->id, 'name' => $manager->name] : null,
            'organizational_title_prefix' => $values['organization.organizational_title_prefix'],
            'position' => $values['organization.position'],
            'personal_salutation' => $values['organization.personal_salutation'],
            'professional_title' => $values['organization.professional_title'],
        ];
    }

    public function snapshot(): array
    {
        $options = $this->options();
        if ($options['manager'] === null) {
            throw ValidationException::withMessages(['organization_recipient' => 'مدیر فعال سازمان داخلی را در تنظیمات سازمان تعیین کنید.']);
        }

        return [
            'internal_organization' => true,
            'manager_user_id' => (int) $options['manager']['id'],
            'name' => $options['manager']['name'],
            'organization_name' => $options['name'],
            'department_name' => null,
            'organizational_title_prefix' => $options['organizational_title_prefix'],
            'position' => $options['position'],
            'personal_salutation' => $options['personal_salutation'],
            'professional_title' => $options['professional_title'],
        ];
    }

    public function forRecipient(bool $selected, ?int $departmentId, string $type): ?array
    {
        if (! $selected) {
            return null;
        }
        if (! in_array($type, ['incoming', 'internal'], true) || $departmentId !== null) {
            throw ValidationException::withMessages(['organization_recipient' => 'مدیر سازمان را جدا از واحد دریافت‌کننده انتخاب کنید.']);
        }

        return $this->snapshot();
    }
}
