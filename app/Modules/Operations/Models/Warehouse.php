<?php

namespace App\Modules\Operations\Models;

use App\Core\Departments\Models\Department;
use Illuminate\Database\Eloquent\Model;

class Warehouse extends Model
{
    protected $table = 'inventory_warehouses';

    protected $guarded = ['id'];

    protected $attributes = ['revision' => 1, 'is_active' => true];

    protected function casts(): array
    {
        return ['department_id' => 'integer', 'revision' => 'integer', 'is_active' => 'boolean'];
    }

    public function department()
    {
        return $this->belongsTo(Department::class);
    }
}
