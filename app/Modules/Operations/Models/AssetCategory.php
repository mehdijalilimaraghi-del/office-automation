<?php

namespace App\Modules\Operations\Models;

use Illuminate\Database\Eloquent\Model;

class AssetCategory extends Model
{
    protected $table = 'asset_categories';

    protected $guarded = ['id'];

    protected $attributes = ['revision' => 1, 'is_active' => true];

    protected function casts(): array
    {
        return ['revision' => 'integer', 'is_active' => 'boolean'];
    }
}
