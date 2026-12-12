<?php

namespace App\Modules\Operations\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class ChatMember extends Model
{
    protected $table = 'chat_members';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['channel_id' => 'integer', 'user_id' => 'integer', 'visible_after_id' => 'integer', 'last_read_id' => 'integer', 'is_active' => 'boolean'];
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
