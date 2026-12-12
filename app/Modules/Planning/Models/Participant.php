<?php

namespace App\Modules\Planning\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class Participant extends Model
{
    protected $table = 'planning_participants';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['meeting_id' => 'integer', 'user_id' => 'integer', 'responded_at' => 'datetime'];
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function meeting()
    {
        return $this->belongsTo(Meeting::class);
    }
}
