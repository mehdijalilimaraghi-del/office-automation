<?php

namespace App\Modules\Operations\Models;

use Illuminate\Database\Eloquent\Model;

class InventoryBalance extends Model
{
    protected $table = 'inventory_balances';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['quantity_milli' => 'integer'];
    }

    public function item()
    {
        return $this->belongsTo(InventoryItem::class);
    }

    public function warehouse()
    {
        return $this->belongsTo(Warehouse::class);
    }
}
