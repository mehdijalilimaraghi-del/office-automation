<?php

namespace App\Modules\Operations\Models;

use App\Models\User;
use App\Modules\Documents\Models\DocumentLink;
use Illuminate\Database\Eloquent\Model;

class EmployeeRecord extends Model
{
    protected $table = 'hr_employee_records';

    protected $guarded = ['id'];

    protected $attributes = ['revision' => 1];

    protected $hidden = ['private_data'];

    protected function casts(): array
    {
        return ['user_id' => 'integer', 'revision' => 'integer', 'private_data' => 'encrypted:array'];
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function documents()
    {
        return $this->morphMany(DocumentLink::class, 'linkable');
    }
}
