<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Notifications\Services\BaleConnections;
use App\Modules\Notifications\Services\BaleDelivery;
use App\Modules\Notifications\Services\TelegramConnections;
use App\Modules\Notifications\Services\TelegramDelivery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class MessengerUserController extends Controller
{
    private function services(string $provider): array
    {
        return match ($provider) {
            'bale' => [app(BaleConnections::class), app(BaleDelivery::class)],
            'telegram' => [app(TelegramConnections::class), app(TelegramDelivery::class)],
            default => abort(404),
        };
    }

    public function check(Request $request, string $provider): JsonResponse
    {
        [$connections, $delivery] = $this->services($provider);
        $user = $request->user();
        abort_unless($user->isActive(), 403);
        $state = $connections->state($user);
        if ($state['enabled'] && ! $state['connected']) {
            if ($delivery instanceof TelegramDelivery) { $delivery->pollForUser($user->id); }
            else { $delivery->poll(); }
            $state = $connections->state($user);
        }
        $pollError = ! $state['connected'] && $connections->bot()?->last_error;
        $freshCode = ! $state['connected'] && $delivery instanceof TelegramDelivery && $delivery->requiresFreshCode($user->id);

        return response()->json([
            'connected' => $state['connected'] && $state['enabled'],
            'message' => ! $state['enabled'] ? 'ربات فعال نیست.' : ($state['connected']
                ? 'حساب شما متصل است.' : ($freshCode ? 'برای روش جدید دریافت تلگرام، یک کد اتصال تازه بسازید و ارسال کنید.'
                    : ($pollError ? 'دریافت پیام از ربات ناموفق بود. از مدیر سامانه بخواهید اتصال ربات را بررسی کند.'
                    : 'هنوز اتصال ثبت نشده است. فرمان اتصال را در گفت‌وگوی خصوصی ربات بفرستید و دوباره بررسی کنید.'))),
        ]);
    }

    public function test(Request $request, string $provider): JsonResponse
    {
        [$connections] = $this->services($provider);
        abort_unless($request->user()->isActive(), 403);
        $status = $connections->sendTest($request->user());

        return response()->json(['status' => $status, 'message' => match ($status) {
            'sent' => 'پیام آزمایشی به حساب متصل شما ارسال شد. گفت‌وگوی ربات را بررسی کنید.',
            'unconnected' => 'ابتدا حساب خود را به ربات فعال متصل کنید.',
            'unknown' => 'نتیجه ارسال مشخص نیست. پیش از تلاش دوباره گفت‌وگوی ربات را بررسی کنید.',
            default => 'پیام آزمایشی ارسال نشد. تنظیمات ربات و دسترسی شبکه را بررسی کنید.',
        }]);
    }
}
