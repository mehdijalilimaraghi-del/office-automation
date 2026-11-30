<?php

declare(strict_types=1);

namespace App\Modules\Telephony\Http\Controllers;

use App\Core\Settings\Services\OrganizationDepartmentRoleService;
use App\Core\Settings\Services\SystemSettingsService;
use App\Modules\Telephony\Models\Extension;
use App\Modules\Telephony\Models\Fax;
use App\Modules\Telephony\Services\FaxAccessService;
use App\Modules\Telephony\Services\FaxConfigurationService;
use App\Modules\Telephony\Services\PbxConfigurationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class FaxController
{
    public function index(Request $request, FaxAccessService $access): Response
    {
        $filters = $request->validate(['direction' => ['nullable', Rule::in(['incoming', 'outgoing'])], 'failed' => ['nullable', 'boolean']]);
        $query = Fax::query()->when($filters['direction'] ?? null, fn ($query, $direction) => $query->where('direction', $direction))
            ->when($request->boolean('failed'), fn ($query) => $query->where('success', false));

        return Inertia::render('Telephony/Faxes', [
            'records' => $query->orderByDesc('occurred_at')->orderByDesc('id')->paginate(25)->withQueryString()->through(fn (Fax $fax) => $this->viewData($fax)),
            'filters' => $filters, 'canSend' => $access->maySend($request->user()),
            'canManage' => $request->user()->hasPermission('settings.manage'), 'timeZone' => config('app.timezone'),
        ]);
    }

    public function show(Request $request, int $fax, FaxAccessService $access): Response
    {
        return Inertia::render('Telephony/Fax', [
            'fax' => $this->viewData(Fax::query()->findOrFail($fax)), 'canSend' => $access->maySend($request->user()),
            'canPrepareLetter' => app(\App\Modules\Correspondence\Services\IncomingLetterPreparationService::class)->canPrepare($request->user()),
            'canManage' => $request->user()->hasPermission('settings.manage'), 'timeZone' => config('app.timezone'),
        ]);
    }

    public function document(Request $request, int $fax): BinaryFileResponse
    {
        $record = Fax::query()->findOrFail($fax);
        $original = $request->boolean('original');
        $path = $original ? $record->original_path : $record->document_path;
        abort_unless($path && Storage::disk('local')->exists($path), 404);
        $headers = ['Content-Type' => $original ? 'image/tiff' : 'application/pdf', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff'];

        return $request->boolean('download') || $original
            ? response()->download(Storage::disk('local')->path($path), 'fax-'.$record->id.($original ? '.tif' : '.pdf'), $headers)->setPrivate()
            : response()->file(Storage::disk('local')->path($path), $headers)->setPrivate();
    }

    public function prepareLetter(Request $request, int $fax): RedirectResponse
    {
        $record = Fax::query()->findOrFail($fax);
        abort_unless($record->direction === 'incoming' && $record->document_path && Storage::disk('local')->exists($record->document_path), 404);
        $file = new \Illuminate\Http\UploadedFile(Storage::disk('local')->path($record->document_path), 'fax-'.$record->id.'.pdf', 'application/pdf', null, true);
        $url = app(\App\Modules\Correspondence\Services\IncomingLetterPreparationService::class)->prepare($request->user(), $file);

        return redirect()->to($url)->with('success', 'فایل فکس به فرم نامه وارده منتقل شد؛ اطلاعات را تکمیل و سپس ثبت کنید.');
    }

    public function settings(FaxConfigurationService $fax): Response
    {
        return Inertia::render('Telephony/FaxSettings', [
            'settings' => $fax->settings(),
            'secretariatReady' => app(OrganizationDepartmentRoleService::class)->activeDepartmentId(OrganizationDepartmentRoleService::SECRETARIAT) !== null,
        ]);
    }

    public function saveSettings(Request $request, SystemSettingsService $settings, FaxConfigurationService $fax, PbxConfigurationService $configuration): RedirectResponse
    {
        $data = $request->validate([
            'enabled' => ['required', 'boolean'], 'auto_detect' => ['required', 'boolean'],
            'number' => ['required', 'string', 'regex:/\A[1-9][0-9]{2,5}\z/', Rule::notIn(['9196', '9197', '9198'])],
            'ident' => ['nullable', 'string', 'regex:/\A\+?[0-9 ]{0,20}\z/'],
            'header' => ['nullable', 'string', 'max:50', 'regex:/\A[\x20-\x7E]*\z/'],
            'max_seconds' => ['required', 'integer', 'between:30,3600'],
        ]);
        if ($data['enabled'] && Extension::query()->where('is_active', true)->where('number', $data['number'])->exists()) {
            throw ValidationException::withMessages(['number' => 'شمارهٔ فکس باید با داخلی‌های تلفنی متفاوت باشد.']);
        }
        $previous = $fax->settings();
        $menu = $configuration->menu();
        $flow = app(\App\Modules\Telephony\Services\CallFlowService::class)->settings();
        if ($previous['enabled'] && (! $data['enabled'] || $data['number'] !== $previous['number'])
            && (($menu['enabled'] && in_array($previous['number'], array_column($menu['choices'], 'number'), true))
                || ($flow['incoming_mode'] === 'extension' && $flow['incoming_number'] === $previous['number']))) {
            throw ValidationException::withMessages(['number' => 'ابتدا مسیر تماس‌ها و کلید راهنما را از شمارهٔ فعلی فکس تغییر دهید.']);
        }
        $data['ident'] ??= '';
        $data['header'] ??= '';
        $settings->set(['telephony.fax' => json_encode($data, JSON_THROW_ON_ERROR)]);

        return back()->with('success', 'تنظیمات فکس ذخیره شد؛ پس از پایان تماس‌ها اعمال می‌شود.');
    }

    private function viewData(Fax $fax): array
    {
        return ['id' => $fax->id, 'direction' => $fax->direction, 'success' => $fax->success, 'result_code' => $fax->result_code,
            'pages' => $fax->pages, 'source_number' => $fax->source_number, 'destination_number' => $fax->destination_number,
            'occurred_at' => $fax->occurred_at->toIso8601String(), 'has_document' => $fax->document_path !== null,
            'show_url' => route('telephony.faxes.show', $fax->id), 'document_url' => $fax->document_path ? route('telephony.faxes.document', $fax->id) : null];
    }
}
