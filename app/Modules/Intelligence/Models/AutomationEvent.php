<?php

namespace App\Modules\Intelligence\Models;

use App\Modules\Planning\Casts\UtcMeetingTime;
use Illuminate\Database\Eloquent\Model;

class AutomationEvent extends Model
{
    protected $table = 'automation_events';

    protected $guarded = ['id'];

    public $timestamps = false;

    protected $attributes = ['depth' => 0];

    protected function casts(): array
    {
        return ['source_id' => 'integer', 'actor_id' => 'integer', 'metadata' => 'array', 'depth' => 'integer', 'created_at' => UtcMeetingTime::class, 'processed_at' => UtcMeetingTime::class];
    }
}
