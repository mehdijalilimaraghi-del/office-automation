<?php

namespace App\Modules\Sales\Models;

use Illuminate\Database\Eloquent\Model;

class TaxDispatch extends Model
{
    protected $table = 'sales_tax_dispatches';

    protected $guarded = ['id'];

    protected $hidden = ['payload', 'receipt', 'buyer_receipt'];

    protected function casts(): array
    {
        return ['reference_accepted_at' => 'immutable_datetime', 'document_id' => 'integer', 'created_by' => 'integer', 'document_revision' => 'integer', 'serial' => 'integer', 'payload' => 'array', 'receipt' => 'array', 'buyer_receipt' => 'array', 'attempts' => 'integer', 'inquiry_attempts' => 'integer', 'issued_at' => 'immutable_datetime', 'sent_at' => 'immutable_datetime', 'last_inquired_at' => 'immutable_datetime', 'next_inquiry_at' => 'immutable_datetime', 'inquiry_locked_until' => 'immutable_datetime'];
    }

    public function document()
    {
        return $this->belongsTo(SalesDocument::class);
    }

    public function toArray(): array
    {
        $out = parent::toArray();
        if (isset($out['serial'])) {
            $out['serial'] = (string) $out['serial'];
        }
        $errors = data_get($this->receipt, 'data.error', []);
        $public = [];
        if (is_array($errors)) {
            foreach (array_slice($errors, 0, 10) as $error) {
                if (is_array($error)) {
                    $public[] = ['code' => mb_substr(is_scalar($error['code'] ?? null) ? (string) $error['code'] : '', 0, 100), 'message' => mb_substr(is_scalar($error['message'] ?? null) ? (string) $error['message'] : 'پاسخ اعتبارسنجی نامعتبر است.', 0, 1000)];
                }
            }
        }
        $out['receipt'] = ['data' => ['error' => $public]];

        return $out;
    }
}
