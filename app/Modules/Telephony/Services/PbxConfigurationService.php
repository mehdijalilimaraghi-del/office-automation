<?php

declare(strict_types=1);

namespace App\Modules\Telephony\Services;

use App\Core\Settings\Services\SystemSettingsService;
use App\Modules\Telephony\Models\Extension;
use Illuminate\Validation\ValidationException;

final class PbxConfigurationService
{
    public function requiredAgentProtocol(): int
    {
        $flow = app(CallFlowService::class)->settings();

        if (isset(app(CallFlowService::class)->audio()['fax_ready'])) {
            return 3;
        }

        return Extension::query()->where('is_active', true)->whereIn('ring_strategy', ['sequential', 'simultaneous', 'queue'])->exists()
            || app(FaxConfigurationService::class)->settings()['enabled'] || (int) $flow['ring_seconds'] !== 30
            || $flow['business_enabled'] || $flow['unavailable_action'] !== 'hangup' || app(CallFlowService::class)->audio() !== [] ? 2 : 1;
    }
    public function destinations(): array
    {
        $numbers = Extension::query()->where('is_active', true)->pluck('number')->all();
        $fax = app(FaxConfigurationService::class)->settings();
        if ($fax['enabled']) {
            $numbers[] = $fax['number'];
        }

        return $numbers;
    }
    public function outgoing(): array
    {
        $value = app(SystemSettingsService::class)->get(['telephony.outgoing' => null])['telephony.outgoing'];

        return $value ? json_decode($value, true, flags: JSON_THROW_ON_ERROR) : ['enabled' => false, 'prefix' => '9'];
    }

    public function menu(): array
    {
        $value = app(SystemSettingsService::class)->get(['telephony.ivr' => null])['telephony.ivr'];

        $menu = $value ? json_decode($value, true, flags: JSON_THROW_ON_ERROR) : [
            'enabled' => false, 'timeout_seconds' => 10, 'retries' => 2,
            'operator_number' => null, 'choices' => [], 'audio_path' => null, 'audio_name' => null,
        ];

        // Existing menus retain their previous timeout/retry behavior until saved.
        return $menu + ['no_input_action' => 'legacy', 'no_input_number' => $menu['operator_number']];
    }

    public function assertNotRouted(string $number): void
    {
        $flow = app(CallFlowService::class)->settings();
        $this->assertNotGroupMember($number);
        if ($flow['business_enabled'] && $flow['closed_action'] === 'operator' && $flow['closed_number'] === $number) {
            throw ValidationException::withMessages(['is_active' => 'ابتدا پاسخ‌گوی خارج از ساعت کاری را تغییر دهید.']);
        }
        if ($flow['incoming_mode'] === 'extension' && $flow['incoming_number'] === $number) {
            throw ValidationException::withMessages(['is_active' => 'ابتدا مقصد اولیهٔ تماس را در سناریوی پاسخ‌گویی تغییر دهید.']);
        }
        if ($flow['unavailable_action'] !== 'hangup' && $flow['operator_number'] === $number) {
            throw ValidationException::withMessages(['is_active' => 'ابتدا داخلی اپراتور را در سناریوی پاسخ‌گویی تغییر دهید.']);
        }
        $menu = $this->menu();
        if ($menu['enabled'] && ($menu['operator_number'] === $number
            || ($menu['no_input_action'] === 'transfer' && $menu['no_input_number'] === $number)
            || in_array($number, array_column($menu['choices'], 'number'), true))) {
            throw ValidationException::withMessages(['is_active' => 'ابتدا مقصد این داخلی را در راهنمای صوتی تغییر دهید.']);
        }
    }

    public function assertNotGroupMember(string $number): void
    {
        if (Extension::query()->where('is_active', true)->get(['ring_members'])->contains(fn (Extension $extension) => in_array($number, $extension->ring_members ?? [], true))) {
            throw ValidationException::withMessages(['is_active' => 'ابتدا این داخلی را از گروه‌های زنگ حذف کنید.']);
        }
    }

    public function manifest(): array
    {
        $extensions = Extension::query()->where('is_active', true)->orderBy('number')->get();
        $menu = $this->menu();
        if ($extensions->isEmpty()) {
            throw ValidationException::withMessages(['configuration' => 'ابتدا حداقل یک داخلی فعال تعریف کنید.']);
        }
        $numbers = $extensions->pluck('number')->all();
        $personalNumbers = $extensions->where('owner_type', 'user')->pluck('number')->all();
        foreach ($extensions->whereIn('ring_strategy', ['simultaneous', 'sequential', 'queue']) as $group) {
            if ($group->owner_type !== 'department' || ! $group->ring_members || count($group->ring_members) > 10
                || array_diff($group->ring_members, $personalNumbers) !== []) {
                throw ValidationException::withMessages(['configuration' => 'اعضای یکی از گروه‌های زنگ فعال نیستند؛ تنظیمات داخلی واحد را بررسی کنید.']);
            }
        }
        $destinations = $this->destinations();
        $flow = app(CallFlowService::class)->settings();
        if ($flow['business_enabled'] && $flow['closed_action'] === 'operator' && ! in_array($flow['closed_number'], $numbers, true)) {
            throw ValidationException::withMessages(['configuration' => 'داخلی پاسخ‌گوی خارج از ساعت کاری فعال نیست.']);
        }
        if ($flow['unavailable_action'] !== 'hangup' && ! in_array($flow['operator_number'], $numbers, true)) {
            throw ValidationException::withMessages(['configuration' => 'اپراتور سناریوی پاسخ‌گویی فعال نیست.']);
        }
        if ($flow['incoming_mode'] === 'extension' && ! in_array($flow['incoming_number'], $destinations, true)) {
            throw ValidationException::withMessages(['configuration' => 'مقصد اولیهٔ تماس فعال نیست.']);
        }
        if ($flow['incoming_mode'] === 'ivr' && ! $menu['enabled']) {
            throw ValidationException::withMessages(['configuration' => 'راهنمای صوتی انتخاب‌شده برای تماس ورودی فعال نیست.']);
        }
        if ($menu['enabled']) {
            foreach (array_filter([$menu['operator_number'], $menu['no_input_action'] === 'transfer' ? $menu['no_input_number'] : null, ...array_column($menu['choices'], 'number')]) as $number) {
                if (! in_array($number, $destinations, true)) {
                    throw ValidationException::withMessages(['configuration' => 'یکی از مقصدهای راهنمای صوتی غیرفعال است. تنظیمات را اصلاح کنید.']);
                }
            }
        }

        $callerNames = app(ExtensionIdentityService::class)->names($extensions);

        return [
            'schema_version' => 1, 'type' => 'office_telephony_configuration',
            'extensions' => $extensions->map(fn (Extension $extension) => $extension->only(['number', 'label', 'owner_type', 'user_id', 'department_id', 'allow_outbound', 'ring_strategy', 'ring_members', 'queue_wait_seconds']) + ['caller_display_name' => $callerNames[$extension->number]])->all(),
            'outgoing' => $this->outgoing(),
            'call_flow' => app(CallFlowService::class)->manifest(),
            'fax' => app(FaxConfigurationService::class)->settings(),
            'incoming' => $flow['incoming_mode'] === 'keep' ? null : ['mode' => $flow['incoming_mode'], 'number' => $flow['incoming_number']],
            'ivr' => [
                'enabled' => $menu['enabled'], 'timeout_seconds' => $menu['timeout_seconds'],
                'retries' => $menu['retries'], 'operator_number' => $menu['operator_number'],
                'choices' => $menu['choices'], 'audio_file' => $menu['audio_path'] ? 'greeting.wav' : null,
                'no_input_action' => $menu['no_input_action'], 'no_input_number' => $menu['no_input_number'],
            ],
        ];
    }
}
