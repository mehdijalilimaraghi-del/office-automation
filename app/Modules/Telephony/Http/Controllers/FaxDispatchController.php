<?php

declare(strict_types=1);

namespace App\Modules\Telephony\Http\Controllers;

use App\Modules\Telephony\Models\Device;
use App\Modules\Telephony\Models\Fax;
use App\Modules\Telephony\Models\FaxJob;
use App\Modules\Telephony\Services\FaxAccessService;
use App\Modules\Telephony\Services\FaxConfigurationService;
use App\Modules\Telephony\Services\FaxDispatchService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class FaxDispatchController
{
    public function index(Request $request, FaxAccessService $access)
    {
        abort_unless($access->maySend($request->user()), 403);

        return Inertia::render('Telephony/FaxDispatch', [
            'jobs' => FaxJob::query()->latest('id')->paginate(25)->through(fn (FaxJob $job) => [...$this->view($job),
                'can_control' => (int) $job->created_by === (int) $request->user()->id || $request->user()->hasPermission('settings.manage')]),
            'devices' => Device::query()->where('status', 'linked')->orderBy('name')->get(['id', 'name']),
            'timeZone' => config('app.timezone'),
        ]);
    }

    public function store(Request $request, FaxAccessService $access)
    {
        abort_unless($access->maySend($request->user()), 403);
        abort_unless(app(FaxConfigurationService::class)->settings()['enabled'], 409, 'Fax is disabled');
        $data = $request->validate([
            'device_id' => ['required', 'integer', Rule::exists('telephony_devices', 'id')->where('status', 'linked')],
            'subject' => ['required', 'string', 'max:150'],
            'destination_number' => ['required', 'string', 'regex:/\A[0-9]{3,20}\z/'],
            'destination_extension' => ['nullable', 'string', 'regex:/\A[0-9*#]{1,20}\z/'],
            'extension_wait_seconds' => ['nullable', 'integer', 'min:1', 'max:60'],
            'document' => ['required', 'file', 'max:20480', 'mimes:pdf,tif,tiff,png,jpg,jpeg,bmp'],
        ]);
        $file = $request->file('document');
        $kind = match ($file->getMimeType()) {
            'application/pdf' => 'pdf', 'image/tiff' => 'tif', 'image/png' => 'png',
            'image/jpeg' => 'jpg', 'image/bmp', 'image/x-ms-bmp' => 'bmp', default => abort(422),
        };
        $path = $file->store('telephony/fax-jobs', 'local');
        abort_unless($path, 500);
        try {
            FaxJob::query()->create([
                'public_id' => (string) Str::uuid(), 'device_id' => $data['device_id'], 'created_by' => $request->user()->id,
                'subject' => $data['subject'], 'destination_number' => $data['destination_number'],
                'destination_extension' => $data['destination_extension'] ?? null, 'extension_wait_seconds' => $data['extension_wait_seconds'] ?? 5,
                'source_kind' => $kind, 'source_path' => $path, 'source_sha256' => hash_file('sha256', $file->getRealPath()),
            ]);
        } catch (\Throwable $error) {
            Storage::disk('local')->delete($path);
            throw $error;
        }

        return back()->with('success', 'فکس در صف ارسال قرار گرفت. نتیجهٔ انتقال در همین صفحه نمایش داده می‌شود.');
    }

    public function cancel(Request $request, int $job, FaxAccessService $access)
    {
        abort_unless($access->maySend($request->user()), 403);
        $record = FaxJob::query()->findOrFail($job);
        abort_unless((int) $record->created_by === (int) $request->user()->id || $request->user()->hasPermission('settings.manage'), 403);
        // An atomic predicate prevents cancellation racing against a start acknowledgement.
        abort_unless(FaxJob::query()->whereKey($job)->whereIn('status', ['queued', 'preparing'])->update(['status' => 'cancelled', 'completed_at' => now()]) === 1, 409);

        return back()->with('success', 'درخواست پیش از شروع شماره‌گیری لغو شد.');
    }

    public function claim(Request $request, FaxDispatchService $service)
    {
        $data = $request->validate(['claim_key' => ['required', 'uuid'], 'supports_destination_extension' => ['sometimes', 'boolean']]);
        $job = $service->claim($request->attributes->get('telephony_device'), $data['claim_key'], (bool) ($data['supports_destination_extension'] ?? false));

        return response()->json(['job' => $job ? [...$this->view($job), 'source_kind' => $job->source_kind, 'source_sha256' => $job->source_sha256] : null])->header('Cache-Control', 'no-store');
    }

    public function resolve(Request $request, int $job, FaxAccessService $access)
    {
        abort_unless($access->maySend($request->user()), 403);
        $request->validate(['reviewed' => ['accepted']]);
        $record = FaxJob::query()->findOrFail($job);
        abort_unless((int) $record->created_by === (int) $request->user()->id || $request->user()->hasPermission('settings.manage'), 403);
        abort_unless(FaxJob::query()->whereKey($job)->where('status', 'needs_review')->update(['status' => 'reviewed', 'completed_at' => now()]) === 1, 409);

        return back()->with('success', 'بررسی درخواست پایان یافت؛ هیچ شماره‌گیری مجددی انجام نشد. در صورت نیاز درخواست تازه ثبت کنید.');
    }

    public function retry(Request $request, int $job, FaxAccessService $access)
    {
        abort_unless($access->maySend($request->user()), 403);
        abort_unless(app(FaxConfigurationService::class)->settings()['enabled'], 409);
        $request->validate(['confirmed' => ['accepted']]);
        $record = FaxJob::query()->findOrFail($job);
        abort_unless((int) $record->created_by === (int) $request->user()->id || $request->user()->hasPermission('settings.manage'), 403);
        \Illuminate\Support\Facades\DB::transaction(function () use ($record, $request): void {
            $root = FaxJob::query()->whereKey($record->retry_root_id ?? $record->id)->lockForUpdate()->firstOrFail();
            $record->refresh();
            abort_unless(in_array($record->status, ['failed', 'reviewed'], true), 409);
            $chain = FaxJob::query()->where(fn ($query) => $query->whereKey($root->id)->orWhere('retry_root_id', $root->id));
            abort_if((clone $chain)->whereIn('status', ['queued', 'preparing', 'sending', 'needs_review'])->exists(), 409);
            $attempt = (int) $chain->max('attempt_number') + 1;
            abort_if($attempt > 3, 409);
            abort_unless($root->device_id && Device::query()->whereKey($root->device_id)->where('status', 'linked')->exists()
                && Storage::disk('local')->exists($root->source_path), 409);
            FaxJob::query()->create([
                'public_id' => (string) Str::uuid(), 'device_id' => $root->device_id, 'created_by' => $request->user()->id,
                'subject' => $root->subject, 'destination_number' => $root->destination_number,
                'destination_extension' => $root->destination_extension, 'extension_wait_seconds' => $root->extension_wait_seconds,
                'source_path' => $root->source_path, 'source_kind' => $root->source_kind, 'source_sha256' => $root->source_sha256,
                'retry_root_id' => $root->id, 'attempt_number' => $attempt,
            ]);
        });

        return back()->with('success', 'یک نوبت تازه با همان فایل و مقصد در صف قرار گرفت؛ ارسال خودکار تکرارشونده فعال نشده است.');
    }

    public function source(Request $request, int $job)
    {
        $record = FaxJob::query()->findOrFail($job);
        $this->authorizeDevice($request, $record);
        abort_unless($record->status === 'preparing', 409);

        return response()->file(Storage::disk('local')->path($record->source_path), ['Content-Type' => 'application/octet-stream', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff'])->setPrivate();
    }

    public function start(Request $request, int $job, FaxDispatchService $service)
    {
        abort_unless(app(FaxConfigurationService::class)->settings()['enabled'], 409);
        $data = $request->validate(['attempt_id' => ['required', 'uuid'], 'prepared_sha256' => ['required', 'regex:/\A[a-f0-9]{64}\z/']]);
        $record = $service->start($request->attributes->get('telephony_device'), FaxJob::query()->findOrFail($job), $this->claimKey($request), $data['attempt_id'], $data['prepared_sha256']);

        return response()->json(['job' => $this->view($record)])->header('Cache-Control', 'no-store');
    }

    public function complete(Request $request, int $job, FaxDispatchService $service)
    {
        $data = $request->validate(['attempt_id' => ['required', 'uuid'], 'fax_id' => ['required', 'integer']]);
        $record = $service->complete($request->attributes->get('telephony_device'), FaxJob::query()->findOrFail($job), $this->claimKey($request), $data['attempt_id'], Fax::query()->findOrFail($data['fax_id']));

        return response()->json(['job' => $this->view($record)])->header('Cache-Control', 'no-store');
    }

    private function claimKey(Request $request): string
    {
        $key = (string) $request->header('X-Office-Fax-Claim');
        abort_unless(Str::isUuid($key), 404);
        return $key;
    }

    private function authorizeDevice(Request $request, FaxJob $job): void
    {
        abort_unless((int) $job->device_id === (int) $request->attributes->get('telephony_device')->id
            && hash_equals(strtolower((string) $job->claim_key), strtolower($this->claimKey($request))), 404);
    }

    private function view(FaxJob $job): array
    {
        return $job->only(['id', 'public_id', 'subject', 'destination_number', 'destination_extension', 'extension_wait_seconds', 'status', 'created_at', 'started_at', 'completed_at', 'fax_id', 'attempt_number']);
    }
}
