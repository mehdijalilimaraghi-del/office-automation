<?php

namespace App\Modules\Sales\Models;

use App\Modules\Tasks\Models\Task;
use Illuminate\Database\Eloquent\Model;

class Activity extends Model
{
    protected $table = 'sales_activities';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['customer_id' => 'integer', 'created_by' => 'integer', 'task_id' => 'integer', 'next_at' => 'datetime'];
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    public function task()
    {
        return $this->belongsTo(Task::class);
    }
}
