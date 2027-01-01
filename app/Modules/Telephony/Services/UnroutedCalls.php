<?php

declare(strict_types=1);

namespace App\Modules\Telephony\Services;

use App\Core\Settings\Services\SystemSettingsService;
use App\Models\User;
use App\Modules\Notifications\Services\NotificationService;
use App\Modules\Telephony\Models\CallRecord;

final class UnroutedCalls
{
    public const KEY = 'telephony.unrouted_calls';

    public function settings(): array
    {
        $raw = app(SystemSettingsService::class)->get([self::KEY => null])[self::KEY];

        $config = json_decode($raw ?? '{}', true);
        return [
            'owner' => $config['owner'] ?? null,
            'recipients' => is_array($config['recipients'] ?? null) ? $config['recipients'] : [],
        ];
    }

    public function assign(CallRecord $record): void
    {
        $settings = $this->settings();
        $ids = array_filter([$settings['owner'], ...$settings['recipients']]);
        foreach (User::query()->where('status', 'active')->whereIn('id', $ids)->get() as $user) {
            $record->followers()->attach($user->id, ['responsible' => $user->id === $settings['owner']]);
            if (in_array($user->id, $settings['recipients'], true)) {
                app(NotificationService::class)->telephonyMissed($user, $record->id, '', $record->result === 'closed', $record->callback_number);
            }
        }
    }
}
