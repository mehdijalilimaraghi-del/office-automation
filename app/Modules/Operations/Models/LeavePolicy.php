<?php

namespace App\Modules\Operations\Models;

use Illuminate\Database\Eloquent\Model;

class LeavePolicy extends Model
{
    protected $table = 'hr_leave_policies';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['deducts_balance' => 'boolean', 'day_minutes' => 'integer', 'is_active' => 'boolean'];
    }
}
