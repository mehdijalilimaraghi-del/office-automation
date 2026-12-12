<?php

namespace App\Modules\Sales\Models;

use Illuminate\Database\Eloquent\Model;

class SalesSetting extends Model
{
    protected $table = 'sales_settings';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['configuration' => 'array', 'revision' => 'integer'];
    }
}
