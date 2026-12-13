<?php

namespace App\Modules\Intelligence\Models;

use Illuminate\Database\Eloquent\Model;

class CrmCallLink extends Model
{
    protected $table = 'crm_call_links';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['call_id' => 'integer', 'customer_id' => 'integer', 'task_id' => 'integer', 'linked_by' => 'integer'];
    }
}
