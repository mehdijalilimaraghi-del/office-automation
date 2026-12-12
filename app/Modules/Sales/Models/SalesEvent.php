<?php

namespace App\Modules\Sales\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class SalesEvent extends Model
{
    protected $table = 'sales_events';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['document_id' => 'integer', 'actor_id' => 'integer', 'revision' => 'integer', 'approval_generation' => 'integer', 'facts' => 'array'];
    }

    public function actor()
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
