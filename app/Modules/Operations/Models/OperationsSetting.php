<?php

namespace App\Modules\Operations\Models;

use Illuminate\Database\Eloquent\Model;

class OperationsSetting extends Model
{
    protected $table = 'operations_settings';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['configuration' => 'array', 'revision' => 'integer'];
    }
}
