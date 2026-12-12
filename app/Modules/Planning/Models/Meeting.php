<?php

namespace App\Modules\Planning\Models;

use App\Models\User;
use App\Modules\Planning\Casts\UtcMeetingTime;
use Illuminate\Database\Eloquent\Model;

class Meeting extends Model
{
    protected $table = 'planning_meetings';

    protected $guarded = ['id'];

    protected $attributes = ['revision' => 1, 'status' => 'draft'];

    protected function casts(): array
    {
        return ['organizer_id' => 'integer', 'revision' => 'integer', 'agenda' => 'array', 'reminder_minutes' => 'integer', 'starts_at' => UtcMeetingTime::class, 'ends_at' => UtcMeetingTime::class];
    }

    public function organizer()
    {
        return $this->belongsTo(User::class, 'organizer_id');
    }

    public function participants()
    {
        return $this->hasMany(Participant::class);
    }

    public function minutes()
    {
        return $this->hasMany(MeetingMinutes::class);
    }

    public function taskLinks()
    {
        return $this->hasMany(MeetingTaskLink::class);
    }
}
