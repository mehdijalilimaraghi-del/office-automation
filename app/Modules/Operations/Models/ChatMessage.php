<?php

namespace App\Modules\Operations\Models;

use App\Models\User;
use App\Modules\Documents\Models\DocumentLink;
use Illuminate\Database\Eloquent\Model;

class ChatMessage extends Model
{
    protected $table = 'chat_messages';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $hidden = ['body', 'fingerprint', 'request_key'];

    protected function casts(): array
    {
        return ['channel_id' => 'integer', 'sender_id' => 'integer', 'body' => 'encrypted', 'created_at' => 'datetime'];
    }

    public function channel()
    {
        return $this->belongsTo(ChatChannel::class);
    }

    public function sender()
    {
        return $this->belongsTo(User::class, 'sender_id');
    }

    public function documents()
    {
        return $this->morphMany(DocumentLink::class, 'linkable');
    }
}
