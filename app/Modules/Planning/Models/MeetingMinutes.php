<?php

namespace App\Modules\Planning\Models;

use Illuminate\Database\Eloquent\Model;

class MeetingMinutes extends Model
{
    public $timestamps = false;

    protected $table = 'planning_minutes';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['meeting_id' => 'integer', 'writer_id' => 'integer', 'version' => 'integer', 'published_at' => 'datetime'];
    }
}
