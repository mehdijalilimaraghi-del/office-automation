<?php

declare(strict_types=1);

namespace App\Modules\Telephony\Services;

use App\Modules\Telephony\Models\CallRecord;
use App\Modules\Telephony\Models\ConfigurationRevision;
use App\Modules\Telephony\Models\Device;
use App\Modules\Telephony\Models\UnitResponsibility;
use App\Core\Departments\Models\Department;
use App\Models\User;
use App\Modules\Notifications\Services\NotificationService;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

final class CallCompletionService
{
    public function receive(Device $device, array $data, ?UploadedFile $audio): CallRecord
    {
        $revision = ConfigurationRevision::query()->where('revision', $data['configuration_revision'])->first();
        if (! $revision) {
            throw ValidationException::withMessages(['configuration_revision' => 'نسخهٔ تنظیمات این تماس شناخته‌شده نیست؛ گزارش در کامپیوتر مرکز تلفن حفظ شود.']);
        }
        $extensions = collect($revision->manifest['extensions'])->keyBy('number');
        $owners = [];
        foreach (['source', 'target'] as $side) {
            $number = $data[$side.'_extension'] ?? null;
            $extension = $number === null ? null : $extensions->get($number);
            if ($number !== null && $extension === null) {
                throw ValidationException::withMessages([$side.'_extension' => 'داخلی در نسخهٔ تنظیمات زمان تماس وجود ندارد.']);
            }
            $owners[$side.'_extension'] = $number;
            $owners[$side.'_user_id'] = ($extension['owner_type'] ?? null) === 'user' ? $extension['user_id'] : null;
            $owners[$side.'_department_id'] = ($extension['owner_type'] ?? null) === 'department' ? $extension['department_id'] : null;
        }
        if ($data['direction'] === 'outgoing'
            && (! ($revision->manifest['outgoing']['enabled'] ?? false) || ! ($extensions->get($data['source_extension'])['allow_outbound'] ?? false))) {
            throw ValidationException::withMessages(['source_extension' => 'تماس خروجی در این نسخه برای داخلی مجاز نبوده است.']);
        }
        $participants = [];
        $participantNumbers = $data['participant_extensions'] ?? [];
        sort($participantNumbers, SORT_STRING);
        foreach ($participantNumbers as $number) {
            $owner = $extensions->get($number);
            if ($owner === null) {
                throw ValidationException::withMessages(['participant_extensions' => 'داخلی مشارکت‌کننده در نسخهٔ تنظیمات زمان تماس وجود ندارد.']);
            }
            $participants[] = ['extension' => $number, 'label' => mb_substr($owner['caller_display_name'] ?? $owner['label'], 0, 160),
                'user_id' => $owner['owner_type'] === 'user' ? $owner['user_id'] : null,
                'department_id' => $owner['owner_type'] === 'department' ? $owner['department_id'] : null];
        }
        $start = CarbonImmutable::parse($data['started_at']);
        $end = CarbonImmutable::parse($data['ended_at']);
        $duration = (int) floor($start->diffInSeconds($end));
        if ($duration < 0 || $duration > 86400 || $end->isAfter(CarbonImmutable::now()->addMinutes(5)) || $data['connected_seconds'] > $duration) {
            throw ValidationException::withMessages(['ended_at' => 'زمان یا مدت تماس معتبر نیست.']);
        }
        $seconds = null;
        $audioHash = null;
        if ($audio) {
            if ($data['result'] !== 'voicemail' || ! ($data['caller_selected_voicemail'] ?? false)) {
                throw ValidationException::withMessages(['audio' => 'ضبط فقط پس از انتخاب صریح پیام‌گیر مجاز است.']);
            }
            $facts = app(WavePromptValidator::class)->inspect($audio);
            if ($facts['seconds'] < 2 || $facts['seconds'] > 120 || $facts['seconds'] > $duration + 1) {
                throw ValidationException::withMessages(['audio' => 'پیام صوتی باید بین ۲ تا ۱۲۰ ثانیه و در محدودهٔ زمان تماس باشد.']);
            }
            $seconds = (int) floor($facts['seconds']);
            $audioHash = hash_file('sha256', $audio->getRealPath());
        } elseif ($data['caller_selected_voicemail'] ?? false) {
            throw ValidationException::withMessages(['audio' => 'فایل پیام صوتی انتخاب‌شده موجود نیست.']);
        }
        $canonical = [
            'external_id' => strtolower($data['external_id']), 'revision' => $revision->revision,
            'direction' => $data['direction'], 'result' => $data['result'], ...$owners,
            'caller_number' => $data['caller_number'] ?? null, 'dialed_number' => $data['dialed_number'] ?? null,
            'started_at' => $start->utc()->format('Y-m-d\TH:i:s.u\Z'), 'ended_at' => $end->utc()->format('Y-m-d\TH:i:s.u\Z'),
            'connected_seconds' => (int) $data['connected_seconds'], 'audio_hash' => $audioHash,
        ];
        // Omit empty participants to preserve legacy completion replay hashes.
        if ($participantNumbers !== []) {
            $canonical['participant_extensions'] = $participantNumbers;
        }
        if (! empty($data['callback_number'])) {
            $canonical['callback_number'] = $data['callback_number'];
        }
        $hash = hash('sha256', json_encode($canonical, JSON_THROW_ON_ERROR));
        $existing = CallRecord::query()->where('external_id', $canonical['external_id'])->first();
        if ($existing) {
            return $this->acknowledge($existing, $device, $hash);
        }
        $path = $audio?->store('telephony/voicemail', 'local');
        if ($audio && ! $path) {
            throw new \RuntimeException('Voicemail storage failed');
        }
        try {
            return DB::transaction(function () use ($device, $revision, $data, $owners, $start, $end, $duration, $seconds, $audioHash, $hash, $canonical, $path, $participants): CallRecord {
                $record = CallRecord::query()->create([
                    'external_id' => $canonical['external_id'], 'device_id' => $device->id, 'configuration_revision_id' => $revision->id,
                    'direction' => $data['direction'], 'result' => $data['result'], ...$owners,
                    'caller_number' => $data['caller_number'] ?? null, 'dialed_number' => $data['dialed_number'] ?? null,
                    'callback_number' => $canonical['callback_number'] ?? null,
                    'caller_name' => $data['direction'] === 'incoming' ? app(CallerDisplayService::class)->forNumber($data['caller_number'] ?? null) : null,
                    'started_at' => $start->setTimezone(config('app.timezone')), 'ended_at' => $end->setTimezone(config('app.timezone')),
                    'duration_seconds' => $duration, 'connected_seconds' => $data['connected_seconds'],
                    'voicemail_path' => $path ?: null, 'voicemail_sha256' => $audioHash,
                    'voicemail_seconds' => $seconds, 'payload_hash' => $hash,
                ]);
                if ($participants !== []) {
                    $record->participants()->createMany($participants);
                }
                if ($record->direction === 'incoming' && ! $record->target_extension && ! $path && $participants === []) {
                    app(UnroutedCalls::class)->assign($record);
                } elseif ($path || (in_array($record->result, ['missed', 'closed'], true) && in_array($record->direction, ['incoming', 'internal'], true))) {
                    $this->notifyMailbox($record);
                }

                return $record;
            }, attempts: 3);
        } catch (\Throwable $error) {
            if ($path) {
                Storage::disk('local')->delete($path);
            }
            if ($error instanceof QueryException && in_array((int) ($error->errorInfo[1] ?? 0), [2601, 2627], true)) {
                $existing = CallRecord::query()->where('external_id', $canonical['external_id'])->first();
                if ($existing) {
                    return $this->acknowledge($existing, $device, $hash);
                }
            }
            throw $error;
        }
    }

    private function acknowledge(CallRecord $record, Device $device, string $hash): CallRecord
    {
        abort_unless((int) $record->device_id === (int) $device->id && hash_equals($record->payload_hash, $hash), 409, 'شناسهٔ گزارش با محتوای دیگری ثبت شده است.');

        return $record;
    }

    private function notifyMailbox(CallRecord $record): void
    {
        $ids = [];
        if ($record->target_user_id) {
            $ids[] = $record->target_user_id;
        } elseif ($record->target_department_id) {
            $department = Department::query()->whereKey($record->target_department_id)->where('is_active', true)->first();
            if ($department) {
                $ids = [$department->manager_id, UnitResponsibility::query()->where('department_id', $department->id)->value('user_id')];
            }
        }
        $access = app(TelephonyAccessService::class);
        foreach (User::query()->whereIn('id', array_filter($ids))->where('status', 'active')->get() as $recipient) {
            if ($access->mayRead($record, $recipient, true)) {
                $notifications = app(NotificationService::class);
                if ($record->voicemail_path) {
                    $notifications->telephonyVoicemail($recipient, $record->id, $record->target_extension);
                } else {
                    $notifications->telephonyMissed($recipient, $record->id, $record->target_extension ?? '', $record->result === 'closed', $record->callback_number);
                }
            }
        }
    }
}
