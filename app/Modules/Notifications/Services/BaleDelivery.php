<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Services;

final class BaleDelivery extends MessengerDelivery
{
    protected string $provider = 'bale';
    protected string $botModel = \App\Modules\Notifications\Models\BaleBot::class;
    protected string $linkModel = \App\Modules\Notifications\Models\BaleLink::class;
}
