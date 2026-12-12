<?php

namespace App\Modules\Operations\Models;

use Illuminate\Database\Eloquent\Model;

class InventoryItem extends Model
{
    protected $table = 'inventory_items';

    protected $guarded = ['id'];

    protected $attributes = ['revision' => 1, 'is_active' => true, 'minimum_milli' => 0];

    protected function casts(): array
    {
        return ['revision' => 'integer', 'minimum_milli' => 'integer', 'is_active' => 'boolean'];
    }
}
