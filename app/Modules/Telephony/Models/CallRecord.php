<?php

declare(strict_types=1);

namespace App\Modules\Telephony\Models;

use Illuminate\Database\Eloquent\Model;

class CallRecord extends Model
{
    protected $table = 'telephony_call_records';

    protected $guarded = [];

    protected $hidden = ['voicemail_path', 'voicemail_sha256', 'payload_hash'];

    public function followers(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $this->belongsToMany(\App\Models\User::class, 'telephony_call_followers')->withPivot('responsible');
    }

    public function participants(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(CallParticipant::class);
    }

    protected function casts(): array
    {
        return ['started_at' => 'immutable_datetime', 'ended_at' => 'immutable_datetime', 'duration_seconds' => 'integer', 'connected_seconds' => 'integer', 'voicemail_seconds' => 'integer'];
    }
}
