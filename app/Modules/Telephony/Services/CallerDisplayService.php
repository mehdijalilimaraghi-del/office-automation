<?php

declare(strict_types=1);

namespace App\Modules\Telephony\Services;

use App\Core\Settings\Services\SystemSettingsService;
use Illuminate\Validation\ValidationException;

final class CallerDisplayService
{
    public const DEFAULT_TEMPLATE = '{name} {department} {organization}';
    public const FIELDS = ['name', 'department', 'organization', 'position'];

    public function template(): string
    {
        return app(SystemSettingsService::class)->get(['telephony.caller_display_template' => self::DEFAULT_TEMPLATE])['telephony.caller_display_template'];
    }

    public function save(string $template): void
    {
        preg_match_all('/\{([^{}]*)\}/u', $template, $matches);
        $stripped = preg_replace('/\{[^{}]*\}/u', '', $template);
        if (! str_contains($template, '{name}') || array_diff($matches[1], self::FIELDS) || preg_match('/[{}\x00-\x1F\x7F]/u', $stripped)) {
            throw ValidationException::withMessages(['template' => 'قالب باید شامل نام باشد و فقط از فیلدهای نام، واحد، سازمان و سمت استفاده کند.']);
        }
        app(SystemSettingsService::class)->set(['telephony.caller_display_template' => trim($template)]);
    }

    public function forNumber(?string $number): ?string
    {
        if (! $number) {
            return null;
        }
        $entry = app(\App\Core\ExternalParties\Services\PhoneIdentityService::class)->findUnique($number);

        return $entry ? $this->format($entry) : 'ثبت نشده';
    }

    public function format(array $entry, ?string $template = null): string
    {
        $values = [];
        foreach (self::FIELDS as $field) {
            $values['{'.$field.'}'] = (string) ($entry[$field] ?? '');
        }
        $value = strtr($template ?? $this->template(), $values);
        $value = preg_replace('/[\x00-\x1F\x7F]/u', ' ', $value);

        return mb_substr(trim(preg_replace('/\s+/u', ' ', $value)), 0, 120);
    }
}