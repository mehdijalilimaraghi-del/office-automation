<?php

declare(strict_types=1);

namespace App\Modules\Telephony\Http\Controllers;

use App\Modules\Telephony\Models\Device;
use App\Modules\Telephony\Services\PbxConfigurationArchive;
use App\Modules\Telephony\Services\CallCompletionService;
use App\Modules\Telephony\Http\Requests\StoreCallCompletionRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class DeviceAgentController
{
    public function callerDirectory(\App\Core\ExternalParties\Services\PhoneIdentityService $identities, \App\Modules\Telephony\Services\CallerDisplayService $display): JsonResponse
    {
        $rows = [];
        $ambiguous = [];
        $template = $display->template();
        $count = 0;
        foreach ($identities->entries() as $entry) {
            abort_if(++$count > 5000, 413);
            $number = $entry['normalized'];
            if (isset($rows[$number])) {
                $ambiguous[$number] = true;
            } else {
                $rows[$number] = ['number' => $number, 'name' => $display->format($entry, $template)];
            }
        }
        $rows = array_values(array_diff_key($rows, $ambiguous));
        $json = json_encode($rows, JSON_THROW_ON_ERROR);
        abort_if(strlen($json) > 900000, 413);

        return response()->json(['entries' => $rows, 'country_code' => config('telephony.country_code'),
            'expires_at' => now()->addMinutes(5)->toIso8601String()])->header('Cache-Control', 'private, no-store');
    }
    public function faxCompletion(\App\Modules\Telephony\Http\Requests\StoreFaxCompletionRequest $request, \App\Modules\Telephony\Services\FaxCompletionService $service): JsonResponse
    {
        $fax = $service->receive($request->attributes->get('telephony_device'), $request->validated(), $request->file('original'), $request->file('document'));

        return response()->json(['external_id' => $fax->external_id, 'fax_id' => $fax->id, 'delivered' => true], headers: ['Cache-Control' => 'no-store']);
    }
    public function completion(StoreCallCompletionRequest $request, CallCompletionService $service): JsonResponse
    {
        $record = $service->receive($request->attributes->get('telephony_device'), $request->validated(), $request->file('audio'));

        return response()->json(['external_id' => $record->external_id, 'record_id' => $record->id, 'delivered' => true])
            ->header('Cache-Control', 'no-store');
    }

    public function pair(Request $request): JsonResponse
    {
        $data = $request->validate([
            'pairing_code' => ['required', 'string', 'regex:/\A[a-f0-9]{64}\z/'],
            'computer_name' => ['required', 'string', 'max:120'],
        ]);
        $token = bin2hex(random_bytes(32));
        $device = DB::transaction(function () use ($data, $token): Device {
            $device = Device::query()->where('status', 'awaiting_pairing')
                ->where('pairing_hash', hash('sha256', $data['pairing_code']))
                ->where('pairing_expires_at', '>', now())->lockForUpdate()->first();
            abort_unless($device, 401);
            $device->update([
                'status' => 'linked', 'computer_name' => $data['computer_name'],
                'pairing_hash' => null, 'pairing_expires_at' => null,
                'token_hash' => hash('sha256', $token), 'paired_at' => now(), 'last_seen_at' => now(),
            ]);

            return $device;
        });

        return response()->json(['device_id' => $device->id, 'name' => $device->name, 'token' => $token])
            ->header('Cache-Control', 'no-store');
    }

    public function heartbeat(Request $request, PbxConfigurationArchive $archive): JsonResponse
    {
        $data = $request->validate([
            'runtime_state' => ['required', 'in:ready,busy,stopped,error'],
            'applied_revision' => ['nullable', 'string', 'regex:/\A[a-f0-9]{64}\z/'],
            'error_code' => ['nullable', 'string', 'max:80', 'regex:/\A[a-z0-9_]+\z/'],
            'agent_protocol' => ['sometimes', 'integer', 'between:1,3'],
        ]);
        $device = $request->attributes->get('telephony_device');
        $device->update([
            'last_seen_at' => now(), 'runtime_state' => $data['runtime_state'],
            'applied_revision' => $data['applied_revision'] ?? $device->applied_revision,
            'error_code' => $data['error_code'] ?? null,
            'agent_protocol' => $data['agent_protocol'] ?? 1,
        ]);
        try {
            $revision = $archive->snapshot()['revision'];
        } catch (ValidationException) {
            $revision = null;
        }

        return response()->json(['configuration_revision' => $revision, 'configuration_ready' => $revision !== null,
            'capabilities' => ['call_participants', 'callback_number', 'extension_presence',...(app(\App\Modules\Intelligence\Services\CrmCalls::class)->enabled()?['crm_live_calls']:[])]])
            ->header('Cache-Control', 'no-store');
    }

    public function configuration(Request $request, PbxConfigurationArchive $archive): BinaryFileResponse
    {
        if ((int) ($request->attributes->get('telephony_device')->agent_protocol ?? 1) < app(\App\Modules\Telephony\Services\PbxConfigurationService::class)->requiredAgentProtocol()) {
            abort(response()->json(['error' => 'configuration_agent_upgrade_required', 'message' => 'برنامهٔ کامپیوتر مرکز تلفن را به‌روز کنید.'], 409)->header('X-Office-Error', 'configuration_agent_upgrade_required'));
        }
        $snapshot = $archive->snapshot();

        return response()->download($archive->build($snapshot), 'office-telephony.zip', [
            'Cache-Control' => 'no-store', 'X-Office-Configuration-Revision' => $snapshot['revision'],
        ])->deleteFileAfterSend(true);
    }
}
