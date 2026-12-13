<?php

namespace App\Http\Controllers;

use App\Support\Operations\Readiness;
use Illuminate\Http\Request;
use Inertia\Inertia;

final class OperationalHealthController extends Controller
{
    public function __invoke(Request $request, Readiness $readiness)
    {
        abort_unless($request->user()->isActive() && $request->user()->hasPermission('settings.manage'), 403);
        $report = $readiness->report();
        if ($request->query('format') === 'json') {
            return response()->json($report)->header('Cache-Control', 'private, no-store');
        }

return Inertia::render('System/Health', ['report' => $report]);
    }
}
