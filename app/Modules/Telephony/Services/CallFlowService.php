<?php

declare(strict_types=1);

namespace App\Modules\Telephony\Services;

use App\Core\Settings\Services\SystemSettingsService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

final class CallFlowService
{
    public const ROLES = ['waiting', 'no_answer', 'busy', 'closed', 'recording', 'farewell', 'fax_ready', 'callback_number'];

    public function settings(): array
    {
        $value = app(SystemSettingsService::class)->get(['telephony.call_flow' => null])['telephony.call_flow'];

        return ($value ? json_decode($value, true, flags: JSON_THROW_ON_ERROR) : []) + [
            'ring_seconds' => 30, 'unavailable_action' => 'hangup', 'operator_number' => null,
            'voicemail_key' => '1', 'operator_key' => '0', 'menu_timeout' => 8, 'message_seconds' => 120,
            'incoming_mode' => 'keep', 'incoming_number' => null,
            'business_enabled' => false, 'business_days' => [7, 1, 2, 3, 4],
            'business_start' => '08:00', 'business_end' => '17:00',
            'closed_action' => 'hangup', 'closed_number' => null,
        ];
    }

    public function audio(): array
    {
        $value = app(SystemSettingsService::class)->get(['telephony.call_audio' => null])['telephony.call_audio'];

        return $value ? json_decode($value, true, flags: JSON_THROW_ON_ERROR) : [];
    }

    public function storeAudio(string $role, UploadedFile $file): void
    {
        abort_unless(in_array($role, self::ROLES, true), 404);
        app(WavePromptValidator::class)->validate($file);
        $path = $file->store('telephony/prompts', 'local');
        if (! $path) {
            throw ValidationException::withMessages(['audio' => 'ذخیرهٔ فایل صوتی ممکن نشد.']);
        }
        try {
            $audio = $this->audio();
            $audio[$role] = ['path' => $path, 'sha256' => hash_file('sha256', $file->getRealPath())];
            app(SystemSettingsService::class)->set(['telephony.call_audio' => json_encode($audio, JSON_THROW_ON_ERROR)]);
        } catch (\Throwable $error) {
            Storage::disk('local')->delete($path);
            throw $error;
        }
    }

    public function manifest(): array
    {
        $flow = $this->settings();
        $flow['business_timezone'] = config('telephony.timezone');
        $flow['audio'] = [];
        foreach ($this->audio() as $role => $asset) {
            if (in_array($role, self::ROLES, true)) {
                $flow['audio'][$role] = ['file' => $role.'.wav', 'sha256' => $asset['sha256']];
            }
        }

        return $flow;
    }

    public function removeAudio(string $role): void
    {
        abort_unless(in_array($role, self::ROLES, true), 404);
        $flow = $this->settings();
        if (($flow['unavailable_action'] === 'voicemail' && in_array($role, ['no_answer', 'recording'], true))
            || ($flow['business_enabled'] && $role === 'closed')) {
            throw ValidationException::withMessages(['audio' => 'این صدا در سناریوی فعال لازم است؛ ابتدا پیام‌گیر یا زمان‌بندی مربوط را غیرفعال کنید یا فایل را جایگزین کنید.']);
        }
        $audio = $this->audio();
        unset($audio[$role]);
        app(SystemSettingsService::class)->set(['telephony.call_audio' => json_encode($audio, JSON_THROW_ON_ERROR)]);
        // Retain private binaries for previously downloaded configuration revisions.
        // Devices apply the new manifest after their current call finishes.
    }
}
