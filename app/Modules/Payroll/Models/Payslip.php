<?php

namespace App\Modules\Payroll\Models;

use Illuminate\Database\Eloquent\Model;

class Payslip extends Model
{
    protected $table = 'payroll_payslips';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['snapshot' => 'encrypted:array', 'year' => 'integer', 'month' => 'integer'];
    }
}
