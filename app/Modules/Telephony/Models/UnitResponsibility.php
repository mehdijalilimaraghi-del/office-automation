<?php

declare(strict_types=1);

namespace App\Modules\Telephony\Models;

use Illuminate\Database\Eloquent\Model;

class UnitResponsibility extends Model
{
    protected $table = 'telephony_unit_responsibilities';

    protected $fillable = ['department_id', 'user_id', 'assigned_by'];

    protected function casts(): array
    {
        return ['department_id' => 'integer', 'user_id' => 'integer', 'assigned_by' => 'integer'];
    }
}
