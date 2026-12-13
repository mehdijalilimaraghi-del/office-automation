<?php

namespace App\Modules\Intelligence\Models;

use Illuminate\Database\Eloquent\Model;

class SlaPolicy extends Model
{
    protected $table = 'sla_policies';

    protected $guarded = ['id'];

    protected $attributes = ['revision' => 1, 'is_active' => false];

    protected function casts(): array
    {
        return ['owner_id' => 'integer', 'department_id' => 'integer', 'statuses' => 'array', 'duration_minutes' => 'integer', 'escalation_minutes' => 'integer', 'is_active' => 'boolean', 'revision' => 'integer'];
    }
}
