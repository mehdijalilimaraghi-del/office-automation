<?php

namespace App\Modules\Planning\Models;

use App\Modules\Tasks\Models\Task;
use Illuminate\Database\Eloquent\Model;

class MeetingTaskLink extends Model
{
    protected $table = 'planning_task_links';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['meeting_id' => 'integer', 'task_id' => 'integer', 'created_by' => 'integer'];
    }

    public function task()
    {
        return $this->belongsTo(Task::class);
    }
}
