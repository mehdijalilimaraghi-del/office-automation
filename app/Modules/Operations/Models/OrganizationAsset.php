<?php

namespace App\Modules\Operations\Models;

use App\Core\Departments\Models\Department;
use App\Models\User;
use App\Modules\Documents\Models\DocumentLink;
use Illuminate\Database\Eloquent\Model;

class OrganizationAsset extends Model
{
    protected $table = 'organization_assets';

    protected $guarded = ['id'];

    protected $attributes = ['revision' => 1, 'state' => 'available'];

    protected function casts(): array
    {
        return ['category_id' => 'integer', 'assigned_user_id' => 'integer', 'department_id' => 'integer', 'revision' => 'integer'];
    }

    public function category()
    {
        return $this->belongsTo(AssetCategory::class);
    }

    public function assignee()
    {
        return $this->belongsTo(User::class, 'assigned_user_id');
    }

    public function department()
    {
        return $this->belongsTo(Department::class);
    }

    public function events()
    {
        return $this->hasMany(AssetEvent::class, 'asset_id');
    }

    public function documents()
    {
        return $this->morphMany(DocumentLink::class, 'linkable');
    }
}
