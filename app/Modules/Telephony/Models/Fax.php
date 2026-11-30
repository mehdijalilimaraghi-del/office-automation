<?php

declare(strict_types=1);

namespace App\Modules\Telephony\Models;

use Illuminate\Database\Eloquent\Model;

class Fax extends Model
{
    protected $table = 'telephony_faxes';

    protected $guarded = [];

    protected $hidden = ['document_path', 'original_path', 'payload_hash', 'document_sha256', 'original_sha256'];

    protected function casts(): array
    {
        return ['success' => 'boolean', 'pages' => 'integer', 'result_code' => 'integer', 'occurred_at' => 'immutable_datetime'];
    }
}
