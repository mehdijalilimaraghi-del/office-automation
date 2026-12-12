<?php

namespace App\Modules\Operations\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class RequestEvent extends Model
{
    public $timestamps = false;

    protected $table = 'operations_request_events';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['request_id' => 'integer', 'actor_id' => 'integer', 'generation' => 'integer', 'created_at' => 'datetime'];
    }

    public function actor()
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
