<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Notifications\Services\BaleConnections;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class BaleController extends Controller
{
    public function edit(BaleConnections $connections): Response
    {
        $bot = $connections->bot();

        return Inertia::render('Core/Settings/Bale', ['bot' => [
            'enabled' => (bool) $bot?->enabled, 'username' => $bot?->username,
            'lastPollAt' => $bot?->last_poll_at?->toIso8601String(), 'lastError' => $bot?->last_error,
        ]]);
    }

    public function configure(Request $request, BaleConnections $connections): RedirectResponse
    {
        $data = $request->validate(['bot_token' => ['nullable', 'string', 'max:256', 'regex:/\A[0-9]+:[A-Za-z0-9_-]+\z/'],
            'enabled' => ['required', 'boolean']]);
        $connections->configure($data['bot_token'] ?? null, (bool) $data['enabled']);

        return back()->with('success', 'تنظیمات ربات بله ذخیره شد.');
    }

    public function pair(Request $request, BaleConnections $connections): RedirectResponse
    {
        $code = $connections->issueCode($request->user());

        return back()->with('bale_pairing_code', $code);
    }

    public function preferences(Request $request, BaleConnections $connections): RedirectResponse
    {
        $data = $request->validate(['notifications' => ['required', 'boolean'], 'reminders' => ['required', 'boolean'],
            'calls' => ['required', 'boolean'], 'previews' => ['required', 'boolean'], 'voice_files' => ['required', 'boolean']]);
        $data['voice_files'] = $data['calls'] && $data['voice_files'];
        $connections->preferences($request->user(), $data);

        return back()->with('success', 'ترجیحات دریافت پیام در بله ذخیره شد.');
    }

    public function disconnect(Request $request, BaleConnections $connections): RedirectResponse
    {
        $connections->disconnect($request->user());

        return back()->with('success', 'اتصال حساب بله قطع شد.');
    }
}
