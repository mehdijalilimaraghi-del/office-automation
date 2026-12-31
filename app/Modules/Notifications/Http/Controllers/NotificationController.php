<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use App\Modules\Notifications\Services\BaleConnections;

final class NotificationController extends Controller
{
    public function index(Request $request, BaleConnections $bale): Response
    {
        $user = $request->user();

        return Inertia::render('Notifications/Index', [
            'messengerRouting' => app(\App\Modules\Notifications\Services\MessengerRouting::class)->state($user),
            'telegram' => [
                ...app(\App\Modules\Notifications\Services\TelegramConnections::class)->state($user),
                'canConfigure' => $user->hasPermission('settings.manage'),
                'pairingCode' => session('telegram_pairing_code'),
                'lastDelivery' => \Illuminate\Support\Facades\DB::table('telegram_deliveries')->where('user_id', $user->id)->orderByDesc('id')->value('status'),
                'lastAudio' => \Illuminate\Support\Facades\DB::table('telegram_deliveries')->where('user_id', $user->id)->whereNotNull('audio_status')->orderByDesc('id')->value('audio_status'),
            ],
            'bale' => [
                ...$bale->state($user),
                'canConfigure' => $user->hasPermission('settings.manage'),
                'pairingCode' => session('bale_pairing_code'),
                'lastDelivery' => \Illuminate\Support\Facades\DB::table('bale_deliveries')->where('user_id', $user->id)
                    ->orderByDesc('id')->value('status'),
                'lastAudio' => \Illuminate\Support\Facades\DB::table('bale_deliveries')->where('user_id', $user->id)
                    ->whereNotNull('audio_status')->orderByDesc('id')->value('audio_status'),
            ],
            'notifications' => $user->notifications()
                ->reorder()
                ->latest()
                ->limit(50)
                ->get()
                ->map(function ($notification) {
                    $type = $notification->data['type'] ?? 'general';

                    $title = match ($type) {
                        'task_assigned' => 'دستورکار جدید به شما تخصیص یافت',
                        'task_referred' => 'دستورکار به شما ارجاع شد',
                        'task_submitted' => 'دستورکار در انتظار تأیید شماست',
                        'task_returned' => 'دستورکار برای اصلاح بازگردانده شد',
                        'task_approved' => 'دستورکار تأیید و تکمیل شد',
                        'task_commented' => 'دیدگاه جدید برای دستورکار',
                        default => $notification->data['title'] ?? 'اعلان',
                    };

                    return [
                        'id' => $notification->id,
                        'type' => $type,
                        'title' => $title,
                        'message' => $notification->data['message'] ?? '',
                        'task_id' => $notification->data['task_id'] ?? null,
                        'url' => $notification->data['url'] ?? null,
                        'read_at' => $notification->read_at?->toIso8601String(),
                        'created_at' => $notification->created_at?->toIso8601String(),
                    ];
                }),
            'unreadCount' => $user->unreadNotifications()->count(),
        ]);
    }

    public function summary(Request $request): \Illuminate\Http\JsonResponse
    {
        $user = $request->user();

        return response()->json([
            'unreadCount' => $user->unreadNotifications()->count(),
            'notifications' => $user->notifications()
                ->reorder()
                ->latest()
                ->limit(7)
                ->get()
                ->map(function ($notification) {
                    $type = $notification->data['type'] ?? 'general';
                    $title = match ($type) {
                        'task_assigned' => 'دستورکار جدید به شما تخصیص یافت',
                        'task_referred' => 'دستورکار به شما ارجاع شد',
                        'task_submitted' => 'دستورکار در انتظار تأیید شماست',
                        'task_returned' => 'دستورکار برای اصلاح بازگردانده شد',
                        'task_approved' => 'دستورکار تأیید و تکمیل شد',
                        'task_commented' => 'دیدگاه جدید برای دستورکار',
                        default => $notification->data['title'] ?? 'اعلان',
                    };

                    return [
                        'id' => $notification->id,
                        'type' => $type,
                        'title' => $title,
                        'message' => $notification->data['message'] ?? '',
                        'url' => $notification->data['url'] ?? null,
                        'read_at' => $notification->read_at?->toIso8601String(),
                        'created_at' => $notification->created_at?->toIso8601String(),
                    ];
                }),
        ]);
    }

    public function markAsRead(Request $request, string $notification): RedirectResponse
    {
        $request->user()->notifications()
            ->whereKey($notification)
            ->firstOrFail()
            ->markAsRead();

        return back();
    }

    public function markAllAsRead(Request $request): RedirectResponse
    {
        $request->user()->unreadNotifications->each->markAsRead();

        return back();
    }
}
