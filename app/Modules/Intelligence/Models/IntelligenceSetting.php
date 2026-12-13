<?php

namespace App\Modules\Intelligence\Models;

use Illuminate\Database\Eloquent\Model;

class IntelligenceSetting extends Model
{
    protected $table = 'intelligence_settings';

    protected $guarded = ['id'];

    protected $attributes = ['revision' => 1];

    protected function casts(): array
    {
        return ['configuration' => 'array', 'revision' => 'integer'];
    }
}
