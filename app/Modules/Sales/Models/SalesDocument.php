<?php

namespace App\Modules\Sales\Models;

use App\Modules\Documents\Models\DocumentLink;
use Illuminate\Database\Eloquent\Model;

class SalesDocument extends Model
{
    protected $table = 'sales_documents';

    protected $attributes = ['invoice_subject' => 'original'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['reference_document_id' => 'integer', 'invoice_root_id' => 'integer', 'customer_id' => 'integer', 'created_by' => 'integer', 'source_id' => 'integer', 'current_approver_id' => 'integer', 'approval_department_id' => 'integer', 'tax_configuration' => 'array', 'customer_snapshot' => 'array', 'issuer_snapshot' => 'array', 'lines' => 'array', 'approval_policy' => 'array', 'approval_step' => 'integer', 'approval_generation' => 'integer', 'revision' => 'integer', 'subtotal_rial' => 'integer', 'discount_rial' => 'integer', 'tax_rial' => 'integer', 'total_rial' => 'integer', 'valid_until' => 'date:Y-m-d', 'submitted_at' => 'datetime', 'approved_at' => 'datetime'];
    }

    public function toArray(): array
    {
        $out = parent::toArray();
        foreach (['subtotal_rial', 'discount_rial', 'tax_rial', 'total_rial'] as $key) {
            if (isset($out[$key])) {
                $out[$key] = (string) $out[$key];
            }
        }if (isset($out['lines'])) {
            foreach ($out['lines'] as &$line) {
                foreach (['unit_price_rial', 'gross_rial', 'discount_rial', 'tax_rial', 'total_rial'] as $key) {
                    if (isset($line[$key])) {
                        $line[$key] = (string) $line[$key];
                    }
                }
            }
        }

        return $out;
    }

    public function reference()
    {
        return $this->belongsTo(self::class, 'reference_document_id');
    }

    public function references()
    {
        return $this->hasMany(self::class, 'reference_document_id');
    }

    public function taxDispatch()
    {
        return $this->hasOne(TaxDispatch::class, 'document_id');
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    public function events()
    {
        return $this->hasMany(SalesEvent::class, 'document_id');
    }

    public function source()
    {
        return $this->belongsTo(self::class, 'source_id');
    }

    public function documents()
    {
        return $this->morphMany(DocumentLink::class, 'linkable');
    }
}
