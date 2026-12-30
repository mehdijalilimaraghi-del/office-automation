<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Models;

use Illuminate\Database\Eloquent\Model;

final class BaleBot extends Model
{
    protected $table = 'bale_bots';

    protected $guarded = [];

    public $incrementing = false;

    protected $hidden = ['token'];

    protected function casts(): array
    {
        return ['token' => 'encrypted', 'enabled' => 'boolean', 'revision' => 'integer', 'update_offset' => 'integer', 'last_poll_at' => 'datetime'];
    }
}
