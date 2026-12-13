<?php

namespace App\Modules\Intelligence\Models;

use App\Modules\Planning\Casts\UtcMeetingTime;
use Illuminate\Database\Eloquent\Model;

class AutomationRule extends Model
{
    protected $table = 'automation_rules';

    protected $guarded = ['id'];

    protected $attributes = ['revision' => 1, 'is_active' => false];

    protected $hidden = ['configuration'];

    protected function casts(): array
    {
        return ['owner_id' => 'integer', 'department_id' => 'integer', 'effective_at' => UtcMeetingTime::class, 'configuration' => 'encrypted:array', 'is_active' => 'boolean', 'revision' => 'integer'];
    }
}
