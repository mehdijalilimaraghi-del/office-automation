<?php

namespace App\Modules\Sales\Models;

use Illuminate\Database\Eloquent\Model;

class CatalogItem extends Model
{
    protected $table = 'sales_catalog_items';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'price_rial' => 'integer'];
    }

    public function toArray(): array
    {
        $out = parent::toArray();
        $out['price_rial'] = (string) $this->price_rial;

        return $out;
    }
}
