<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Models;

use Illuminate\Database\Eloquent\Model;

final class TelegramLink extends Model
{
    protected $table = 'telegram_links';

    protected $guarded = [];

    protected $hidden = ['chat_id', 'chat_hash'];

    protected function casts(): array
    {
        return ['chat_id' => 'encrypted', 'bot_revision' => 'integer', 'notifications' => 'boolean',
            'reminders' => 'boolean', 'calls' => 'boolean', 'previews' => 'boolean', 'voice_files' => 'boolean'];
    }
}
