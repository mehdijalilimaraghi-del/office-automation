<?php

namespace App\Modules\Operations\Models;

use Illuminate\Database\Eloquent\Model;

class InventoryEntry extends Model
{
    protected $table = 'inventory_entries';

    public $timestamps = false;

    public function balance()
    {
        return $this->belongsTo(InventoryBalance::class);
    }

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['delta_milli' => 'integer', 'balance_after_milli' => 'integer', 'created_at' => 'datetime'];
    }
}
