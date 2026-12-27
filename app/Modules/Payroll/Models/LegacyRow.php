<?php

namespace App\Modules\Payroll\Models;

use Illuminate\Database\Eloquent\Model;

class LegacyRow extends Model
{
    protected $table = 'payroll_legacy_rows';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['payload' => 'encrypted:array', 'legacy_employee_id' => 'integer'];
    }
}
