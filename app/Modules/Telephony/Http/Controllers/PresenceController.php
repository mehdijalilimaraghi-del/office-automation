<?php

declare(strict_types=1);

namespace App\Modules\Telephony\Http\Controllers;

use App\Modules\Telephony\Services\ExtensionPresenceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class PresenceController
{
    public function index(ExtensionPresenceService $presence): JsonResponse
    {
        return response()->json($presence->snapshot())->header('Cache-Control', 'no-store');
    }

    public function report(Request $request, ExtensionPresenceService $presence): JsonResponse
    {
        $data = $request->validate([
            'configuration_revision' => ['required', 'string', 'regex:/\A[a-f0-9]{64}\z/'],
            'extensions' => ['present', 'array', 'max:1000'],
            'extensions.*' => ['array:number,state'],
            'extensions.*.number' => ['required', 'string', 'regex:/\A[1-9][0-9]{2,5}\z/', 'distinct'],
            'extensions.*.state' => ['required', 'in:available,ringing,busy,offline,unknown'],
        ]);
        $presence->report($request->attributes->get('telephony_device'), $data);

        return response()->json(['accepted' => true])->header('Cache-Control', 'no-store');
    }
}
