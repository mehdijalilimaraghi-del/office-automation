<?php

namespace App\Modules\Operations\Models;

use Illuminate\Database\Eloquent\Model;

class ChatChannel extends Model
{
    protected $table = 'chat_channels';

    protected $guarded = ['id'];

    protected $attributes = ['revision' => 1, 'is_archived' => false];

    protected function casts(): array
    {
        return ['created_by' => 'integer', 'department_id' => 'integer', 'revision' => 'integer', 'is_archived' => 'boolean'];
    }

    public function members()
    {
        return $this->hasMany(ChatMember::class, 'channel_id');
    }

    public function messages()
    {
        return $this->hasMany(ChatMessage::class, 'channel_id');
    }
}
