<?php

namespace App\Modules\Intelligence\Models;

use App\Modules\Planning\Casts\UtcMeetingTime;
use Illuminate\Database\Eloquent\Model;

class AutomationRun extends Model
{
    protected $table = 'automation_runs';

    protected $guarded = ['id'];

    protected $attributes = ['status' => 'pending', 'attempts' => 0];

    protected $hidden = ['snapshot'];

    protected function casts(): array
    {
        return ['rule_id' => 'integer', 'event_id' => 'integer', 'rule_revision' => 'integer', 'snapshot' => 'encrypted:array', 'attempts' => 'integer', 'next_at' => UtcMeetingTime::class, 'finished_at' => UtcMeetingTime::class];
    }
}
