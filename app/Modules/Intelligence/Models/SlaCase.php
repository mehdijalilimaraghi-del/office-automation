<?php

namespace App\Modules\Intelligence\Models;

use App\Modules\Planning\Casts\UtcMeetingTime;
use Illuminate\Database\Eloquent\Model;

class SlaCase extends Model
{
    protected $table = 'sla_cases';

    protected $guarded = ['id'];

    protected $attributes = ['status' => 'open'];

    protected function casts(): array
    {
        return ['policy_id' => 'integer', 'policy_revision' => 'integer', 'source_id' => 'integer', 'due_at' => UtcMeetingTime::class, 'warned_at' => UtcMeetingTime::class, 'escalated_at' => UtcMeetingTime::class, 'checked_at' => UtcMeetingTime::class];
    }
}
