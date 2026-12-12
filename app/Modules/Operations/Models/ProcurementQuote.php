<?php

namespace App\Modules\Operations\Models;

use Illuminate\Database\Eloquent\Model;

class ProcurementQuote extends Model
{
    protected $table = 'procurement_quotes';

    protected $guarded = ['id'];

    protected $attributes = ['revision' => 1];

    protected function casts(): array
    {
        return ['case_id' => 'integer', 'external_organization_id' => 'integer', 'external_contact_id' => 'integer', 'recorded_by' => 'integer', 'revision' => 'integer', 'delivery_days' => 'integer', 'total_rial' => 'string', 'lines' => 'array', 'supplier_snapshot' => 'array'];
    }

    public function procurementCase()
    {
        return $this->belongsTo(ProcurementCase::class, 'case_id');
    }
}
