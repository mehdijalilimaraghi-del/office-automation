<?php

declare(strict_types=1);

namespace App\Modules\Telephony\Http\Controllers;

use App\Core\Settings\Services\SystemSettingsService;
use App\Models\User;
use App\Modules\Telephony\Services\UnroutedCalls;
use App\Modules\Telephony\Models\Extension;
use App\Modules\Telephony\Services\CallFlowService;
use App\Modules\Telephony\Services\PbxConfigurationService;
use App\Modules\Telephony\Services\FaxConfigurationService;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class CallFlowController
{
    public function index(CallFlowService $service): Response
    {
        $staff = User::query()->where('status', 'active')->orderBy('name')->get(['id', 'name']);
        $follow = app(UnroutedCalls::class)->settings();
        $ids = $staff->modelKeys();
        return Inertia::render('Telephony/Scenarios', [
            'flow' => $service->settings(), 'audioRoles' => array_keys($service->audio()),
            'businessTimezone' => config('telephony.timezone'),
            'followUp' => [
                'owner' => in_array($follow['owner'], $ids, true) ? $follow['owner'] : null,
                'recipients' => array_values(array_intersect($follow['recipients'], $ids)),
            ],
            'staff' => $staff->map->only(['id', 'name']),
            'callerDisplayTemplate' => app(\App\Modules\Telephony\Services\CallerDisplayService::class)->template(),
            'extensions' => Extension::query()->where('is_active', true)->orderBy('number')->get(['number', 'label']),
            'fax' => app(FaxConfigurationService::class)->settings(),
        ]);
    }

    public function saveFollowUp(Request $request, SystemSettingsService $settings): RedirectResponse
    {
        $active = Rule::exists('users', 'id')->where('status', 'active');
        $data = $request->validate([
            'owner' => ['present', 'nullable', 'integer', $active],
            'recipients' => ['present', 'array', 'max:300'],
            'recipients.*' => ['integer', 'distinct', $active],
        ], ['exists' => 'فقط کاربران فعال را انتخاب کنید.']);
        $settings->set([UnroutedCalls::KEY => json_encode([
            'owner' => $data['owner'] ? (int) $data['owner'] : null,
            'recipients' => array_values(array_map('intval', $data['recipients'])),
        ], JSON_THROW_ON_ERROR)]);

        return back()->with('success', 'تنظیمات پیگیری تماس‌های بدون داخلی ذخیره شد.');
    }

    public function saveCallerDisplay(Request $request, \App\Modules\Telephony\Services\CallerDisplayService $service): RedirectResponse
    {
        $data = $request->validate(['template' => ['required', 'string', 'max:180']]);
        $service->save($data['template']);

        return back()->with('success', 'قالب نام نمایشی ذخیره شد؛ پس از همگام‌سازی دفتر تلفن، در تماس‌های جدید استفاده می‌شود.');
    }

    public function save(Request $request, CallFlowService $service, SystemSettingsService $settings): RedirectResponse
    {
        $data = $request->validate([
            'ring_seconds' => ['required', 'integer', 'between:5,90'],
            'unavailable_action' => ['required', Rule::in(['hangup', 'operator', 'voicemail'])],
            'operator_number' => ['nullable', 'required_unless:unavailable_action,hangup', 'string', Rule::exists('telephony_extensions', 'number')->where('is_active', true)],
            'voicemail_key' => ['required', 'string', 'regex:/\A[0-9]\z/'],
            'operator_key' => ['required', 'string', 'different:voicemail_key', 'regex:/\A[0-9]\z/'],
            'menu_timeout' => ['required', 'integer', 'between:3,30'],
            'message_seconds' => ['required', 'integer', 'between:10,120'],
            'incoming_mode' => ['sometimes', 'required', Rule::in(['keep', 'ivr', 'extension'])],
            'incoming_number' => ['exclude_unless:incoming_mode,extension', 'required', 'string', Rule::in(app(PbxConfigurationService::class)->destinations())],
            'business_enabled' => ['sometimes', 'boolean'],
            'business_days' => ['sometimes', 'array', 'min:1', 'max:7'],
            'business_days.*' => ['required', 'integer', 'between:1,7', 'distinct'],
            'business_start' => ['sometimes', 'date_format:H:i'],
            'business_end' => ['sometimes', 'date_format:H:i'],
            'closed_action' => ['sometimes', Rule::in(['hangup', 'operator'])],
            'closed_number' => ['nullable', 'string', Rule::exists('telephony_extensions', 'number')->where('is_active', true)],
        ], [
            'business_days.min' => 'حداقل یک روز پاسخ‌گویی را انتخاب کنید.',
            'business_start.date_format' => 'ساعت شروع پاسخ‌گویی را به‌صورت معتبر وارد کنید.',
            'business_end.date_format' => 'ساعت پایان پاسخ‌گویی را به‌صورت معتبر وارد کنید.',
        ]);
        $updated = array_replace($service->settings(), $data);
        if ($updated['business_enabled']) {
            $errors = [];
            if (! $updated['business_days']) {
                $errors['business_days'] = 'حداقل یک روز پاسخ‌گویی را انتخاب کنید.';
            }
            if ($updated['business_start'] === $updated['business_end']) {
                $errors['business_end'] = 'ساعت پایان پاسخ‌گویی باید با ساعت شروع متفاوت باشد.';
            }
            if (! isset($service->audio()['closed'])) {
                $errors['business_enabled'] = 'فایل صوتی «خارج از ساعت کاری» هنوز ذخیره نشده است. در تب «فایل‌های صوتی»، آن را بارگذاری و ذخیره کنید؛ سپس زمان‌بندی را ذخیره کنید.';
            }
            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
            }
            if ($updated['closed_action'] === 'operator' && ! $updated['closed_number']) {
                throw ValidationException::withMessages(['closed_number' => 'داخلی پاسخ‌گوی خارج از ساعت کاری را انتخاب کنید.']);
            }
        }
        if (($data['incoming_mode'] ?? null) === 'ivr' && ! app(PbxConfigurationService::class)->menu()['enabled']) {
            throw ValidationException::withMessages(['incoming_mode' => 'ابتدا پیام راهنما و کلیدهای آن را فعال کنید.']);
        }
        if ($data['unavailable_action'] === 'voicemail') {
            foreach (['no_answer', 'recording'] as $role) {
                if (! isset($service->audio()[$role])) {
                    throw ValidationException::withMessages(['unavailable_action' => 'ابتدا صدای پیشنهاد پیام‌گیر و دستور ضبط پیام را بارگذاری کنید.']);
                }
            }
        }
        $settings->set(['telephony.call_flow' => json_encode($updated, JSON_THROW_ON_ERROR)]);

        return back()->with('success', 'سناریوی پاسخ‌گویی ذخیره شد؛ پس از پایان تماس‌ها روی مرکز تلفن اعمال می‌شود.');
    }

    public function upload(Request $request, string $role, CallFlowService $service): RedirectResponse
    {
        $request->validate(['audio' => ['required', 'file', 'max:20480']], [
            'audio.uploaded' => app(\App\Modules\Telephony\Services\WavePromptValidator::class)->uploadErrorMessage($request->file('audio')),
            'audio.max' => 'حجم فایل صوتی نباید بیشتر از ۲۰ مگابایت باشد.',
            'audio.required' => 'فایل صوتی را انتخاب کنید.',
        ]);
        $service->storeAudio($role, $request->file('audio'));

        return back()->with('success', 'فایل صوتی ذخیره شد.');
    }

    public function audio(string $role, CallFlowService $service): BinaryFileResponse
    {
        abort_unless(in_array($role, CallFlowService::ROLES, true), 404);
        $path = $service->audio()[$role]['path'] ?? null;
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return response()->file(Storage::disk('local')->path($path), ['Content-Type' => 'audio/wav', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function removeAudio(string $role, CallFlowService $service): RedirectResponse
    {
        $service->removeAudio($role);

        return back()->with('success', 'فایل صوتی از این مرحله حذف شد؛ تغییر پس از پایان تماس‌ها اعمال می‌شود.');
    }
}
