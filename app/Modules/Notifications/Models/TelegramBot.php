<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Models;

use Illuminate\Database\Eloquent\Model;

final class TelegramBot extends Model
{
    protected $table = 'telegram_bots';

    protected $guarded = [];

    public $incrementing = false;

    protected $hidden = ['token', 'transport_config'];

    protected function casts(): array
    {
        return ['token' => 'encrypted', 'transport_config' => 'encrypted:array', 'enabled' => 'boolean', 'revision' => 'integer', 'update_offset' => 'integer', 'last_poll_at' => 'datetime'];
    }
}
