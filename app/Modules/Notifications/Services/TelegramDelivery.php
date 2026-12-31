<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Services;

final class TelegramDelivery extends MessengerDelivery
{
    protected string $provider = 'telegram';
    protected string $botModel = \App\Modules\Notifications\Models\TelegramBot::class;
    protected string $linkModel = \App\Modules\Notifications\Models\TelegramLink::class;
}
