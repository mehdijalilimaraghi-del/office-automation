<?php

namespace App\Modules\Operations\Models;

use App\Modules\Documents\Models\DocumentLink;
use Illuminate\Database\Eloquent\Model;

class ProcurementCase extends Model
{
    protected $table = 'procurement_cases';

    protected $guarded = ['id'];

    protected $attributes = ['revision' => 1, 'status' => 'open'];

    protected function casts(): array
    {
        return ['request_id' => 'integer', 'created_by' => 'integer', 'order_request_id' => 'integer', 'revision' => 'integer'];
    }

    public function request()
    {
        return $this->belongsTo(BusinessRequest::class);
    }

    public function quotes()
    {
        return $this->hasMany(ProcurementQuote::class, 'case_id');
    }

    public function documents()
    {
        return $this->morphMany(DocumentLink::class, 'linkable');
    }
}
