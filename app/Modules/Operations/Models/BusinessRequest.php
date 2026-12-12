<?php

namespace App\Modules\Operations\Models;

use App\Core\Departments\Models\Department;
use App\Models\User;
use App\Modules\Documents\Models\DocumentLink;
use Illuminate\Database\Eloquent\Model;

class BusinessRequest extends Model
{
    protected $table = 'operations_requests';

    protected $guarded = ['id'];

    protected $attributes = ['revision' => 1, 'generation' => 0, 'approval_step' => 0, 'status' => 'draft'];

    protected $hidden = ['payload'];

    protected function casts(): array
    {
        return ['requester_id' => 'integer', 'department_id' => 'integer', 'revision' => 'integer', 'generation' => 'integer', 'approval_step' => 'integer', 'current_approver_id' => 'integer', 'approval_department_id' => 'integer', 'payload' => 'encrypted:array', 'approval_policy' => 'array', 'submitted_at' => 'datetime', 'approved_at' => 'datetime', 'fulfilled_at' => 'datetime'];
    }

    public function requester()
    {
        return $this->belongsTo(User::class, 'requester_id');
    }

    public function department()
    {
        return $this->belongsTo(Department::class);
    }

    public function events()
    {
        return $this->hasMany(RequestEvent::class, 'request_id');
    }

    public function documents()
    {
        return $this->morphMany(DocumentLink::class, 'linkable');
    }
}
