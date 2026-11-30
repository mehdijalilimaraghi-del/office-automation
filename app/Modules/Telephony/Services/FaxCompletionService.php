<?php

declare(strict_types=1);

namespace App\Modules\Telephony\Services;

use App\Core\Departments\Models\Department;
use App\Core\Settings\Services\OrganizationDepartmentRoleService;
use App\Models\User;
use App\Modules\Notifications\Services\NotificationService;
use App\Modules\Telephony\Models\Device;
use App\Modules\Telephony\Models\Fax;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

final class FaxCompletionService
{
    public function receive(Device $device, array $data, ?UploadedFile $original, ?UploadedFile $document): Fax
    {
        $time = CarbonImmutable::parse($data['occurred_at']);
        if ($time->isAfter(CarbonImmutable::now()->addMinutes(5)) || ($data['success'] && (int) $data['result_code'] !== 0)) {
            throw ValidationException::withMessages(['occurred_at' => 'زمان یا نتیجهٔ فکس معتبر نیست.']);
        }
        $documentPages = 0;
        if ($original) {
            $pages = app(FaxTiffInspector::class)->pages($original);
            $documentPages = $pages;
            if ($pages < (int) $data['pages'] || ($data['success'] && $pages !== (int) $data['pages']) || ! $document) {
                throw ValidationException::withMessages(['pages' => 'تعداد صفحات گزارش با فایل فکس یکسان نیست.']);
            }
            $stream = fopen($document->getRealPath(), 'rb');
            if ($stream === false) {
                throw ValidationException::withMessages(['document' => 'فایل PDF قابل خواندن نیست.']);
            }
            try {
                $header = fread($stream, 8);
                if (! str_starts_with($header, '%PDF-1.') || fseek($stream, max(0, $document->getSize() - 1024)) !== 0 || ! str_contains(stream_get_contents($stream), '%%EOF')) {
                    throw ValidationException::withMessages(['document' => 'نسخهٔ قابل نمایش PDF فکس معتبر نیست.']);
                }
            } finally {
                fclose($stream);
            }
        } elseif ((int) $data['pages'] !== 0 || $document || $data['success']) {
            throw ValidationException::withMessages(['original' => 'فکس دارای صفحه باید فایل اصلی و نسخهٔ PDF داشته باشد.']);
        }
        $facts = [
            'external_id' => strtolower($data['external_id']), 'direction' => $data['direction'],
            'success' => (bool) $data['success'], 'result_code' => (int) $data['result_code'], 'pages' => (int) $data['pages'],
            'source_number' => $data['source_number'] ?? null, 'destination_number' => $data['destination_number'] ?? null,
            'occurred_at' => $time->utc()->format('Y-m-d\TH:i:s.u\Z'),
            'original_sha256' => $original ? hash_file('sha256', $original->getRealPath()) : null,
            'document_sha256' => $document ? hash_file('sha256', $document->getRealPath()) : null,
        ];
        $hash = hash('sha256', json_encode($facts, JSON_THROW_ON_ERROR));
        $existing = Fax::query()->where('external_id', $facts['external_id'])->first();
        if ($existing) {
            return $this->acknowledge($existing, $device, $hash);
        }
        $departmentId = app(OrganizationDepartmentRoleService::class)->activeDepartmentId(OrganizationDepartmentRoleService::SECRETARIAT);
        if (! $departmentId) {
            throw ValidationException::withMessages(['secretariat' => 'واحد دبیرخانه فعال تعیین نشده است؛ فایل در کامپیوتر مرکز تلفن حفظ و پس از اصلاح دوباره ارسال شود.']);
        }
        $paths = [];
        try {
            foreach (['original' => $original, 'document' => $document] as $kind => $file) {
                if ($file) {
                    $path = $file->store('telephony/faxes', 'local');
                    if (! $path) {
                        throw new \RuntimeException('Private fax storage failed');
                    }
                    $paths[$kind.'_path'] = $path;
                }
            }

            return DB::transaction(function () use ($facts, $device, $departmentId, $paths, $hash, $time, $documentPages): Fax {
                $fax = Fax::query()->create([...$facts, ...$paths, 'device_id' => $device->id, 'department_id' => $departmentId,
                    'occurred_at' => $time->setTimezone(config('app.timezone')), 'payload_hash' => $hash]);
                if ($fax->direction === 'incoming' && $fax->document_path) {
                    $department = Department::query()->findOrFail($departmentId);
                    $ids = $department->members()->pluck('users.id')->push($department->manager_id)->filter()->unique();
                    foreach (User::query()->whereIn('id', $ids)->where('status', 'active')->get() as $recipient) {
                        if (app(FaxAccessService::class)->mayRead($recipient)) {
                            app(NotificationService::class)->faxReceived($recipient, $fax->id, $documentPages);
                        }
                    }
                }

                return $fax;
            }, attempts: 3);
        } catch (\Throwable $error) {
            foreach ($paths as $path) {
                Storage::disk('local')->delete($path);
            }
            if ($error instanceof QueryException && in_array((int) ($error->errorInfo[1] ?? 0), [2601, 2627], true)) {
                $existing = Fax::query()->where('external_id', $facts['external_id'])->first();
                if ($existing) {
                    return $this->acknowledge($existing, $device, $hash);
                }
            }
            throw $error;
        }
    }

    private function acknowledge(Fax $fax, Device $device, string $hash): Fax
    {
        abort_unless((int) $fax->device_id === (int) $device->id && hash_equals($fax->payload_hash, $hash), 409);

        return $fax;
    }
}
