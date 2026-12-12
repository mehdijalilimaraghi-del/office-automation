<?php

namespace App\Modules\Sales\Models;

use Illuminate\Database\Eloquent\Model;

class Opportunity extends Model
{
    protected $table = 'sales_opportunities';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['customer_id' => 'integer', 'owner_id' => 'integer', 'expected_at' => 'date:Y-m-d', 'estimated_rial' => 'integer', 'revision' => 'integer'];
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    public function toArray(): array
    {
        $out = parent::toArray();
        $out['estimated_rial'] = (string) $this->estimated_rial;

        return $out;
    }
}
