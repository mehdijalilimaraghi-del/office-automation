<?php

namespace App\Modules\Planning\Models;

use App\Modules\Planning\Casts\UtcMeetingTime;
use App\Modules\Tasks\Models\Task;
use Illuminate\Database\Eloquent\Model;

class TaskRecurrence extends Model
{
    protected $table = 'planning_recurrences';

    protected $guarded = ['id'];

    protected $attributes = ['revision' => 1, 'is_active' => true];

    protected $hidden = ['snapshot'];

    protected function casts(): array
    {
        return ['owner_id' => 'integer', 'template_task_id' => 'integer', 'snapshot' => 'array', 'next_at' => UtcMeetingTime::class, 'anchor_day' => 'integer', 'is_active' => 'boolean', 'revision' => 'integer'];
    }

    public function template()
    {
        return $this->belongsTo(Task::class, 'template_task_id');
    }
}
