<?php

namespace App\Modules\Payroll\Models;

use Illuminate\Database\Eloquent\Model;

class PayrollEntry extends Model
{
    protected $table = 'payroll_entries';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['payload' => 'encrypted:array', 'year' => 'integer', 'month' => 'integer', 'day' => 'integer', 'revision' => 'integer'];
    }
}
