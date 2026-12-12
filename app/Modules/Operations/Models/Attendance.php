<?php

namespace App\Modules\Operations\Models;

use App\Models\User;
use App\Modules\Planning\Casts\UtcMeetingTime;
use Illuminate\Database\Eloquent\Model;

class Attendance extends Model
{
    protected $table = 'hr_attendance';

    protected $guarded = ['id'];

    protected $attributes = ['revision' => 1];

    protected function casts(): array
    {
        return ['user_id' => 'integer', 'actor_id' => 'integer', 'revision' => 'integer', 'checked_in_at' => UtcMeetingTime::class, 'checked_out_at' => UtcMeetingTime::class];
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
