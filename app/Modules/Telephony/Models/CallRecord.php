<?php

declare(strict_types=1);

namespace App\Modules\Telephony\Models;

use Illuminate\Database\Eloquent\Model;

class CallRecord extends Model
{
    protected $table = 'telephony_call_records';

    protected $guarded = [];

    protected $hidden = ['voicemail_path', 'voicemail_sha256', 'payload_hash'];

    protected function casts(): array
    {
        return ['started_at' => 'immutable_datetime', 'ended_at' => 'immutable_datetime', 'duration_seconds' => 'integer', 'connected_seconds' => 'integer', 'voicemail_seconds' => 'integer'];
    }
}
