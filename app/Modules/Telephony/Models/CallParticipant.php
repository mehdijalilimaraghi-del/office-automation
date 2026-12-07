<?php

declare(strict_types=1);

namespace App\Modules\Telephony\Models;

use Illuminate\Database\Eloquent\Model;

final class CallParticipant extends Model
{
    protected $table = 'telephony_call_participants';
    public $timestamps = false;
    protected $guarded = [];
}
