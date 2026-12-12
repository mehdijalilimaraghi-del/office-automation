<?php

namespace App\Modules\Operations\Models;

use Illuminate\Database\Eloquent\Model;

class OperationsNotice extends Model
{
    public $timestamps = false;

    protected $table = 'operations_notices';

    protected $guarded = ['id'];

    protected $hidden = ['payload'];

    protected function casts(): array
    {
        return ['request_id' => 'integer', 'recipient_id' => 'integer', 'payload' => 'encrypted:array', 'created_at' => 'datetime', 'sent_at' => 'datetime'];
    }
}
