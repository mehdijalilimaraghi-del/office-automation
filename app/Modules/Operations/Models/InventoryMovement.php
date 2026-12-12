<?php

namespace App\Modules\Operations\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class InventoryMovement extends Model
{
    protected $table = 'inventory_movements';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['actor_id' => 'integer', 'request_id' => 'integer', 'recipient_id' => 'integer', 'reversal_of' => 'integer', 'created_at' => 'datetime'];
    }

    public function actor()
    {
        return $this->belongsTo(User::class);
    }

    public function entries()
    {
        return $this->hasMany(InventoryEntry::class, 'movement_id');
    }
}
