<?php

namespace App\Modules\Operations\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class EmployeeHistory extends Model
{
    protected $table = 'hr_employee_history';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $hidden = ['snapshot'];

    protected function casts(): array
    {
        return ['record_id' => 'integer', 'actor_id' => 'integer', 'revision' => 'integer', 'snapshot' => 'encrypted:array', 'created_at' => 'datetime'];
    }

    public function actor()
    {
        return $this->belongsTo(User::class);
    }
}
