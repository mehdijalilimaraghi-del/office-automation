<?php

declare(strict_types=1);

namespace App\Modules\Telephony\Models;

use Illuminate\Database\Eloquent\Model;

class FaxJob extends Model
{
    protected $table = 'telephony_fax_jobs';
    protected $guarded = [];
    protected $hidden = ['source_path', 'claim_key', 'prepared_sha256'];

    protected function casts(): array
    {
        return ['claimed_at' => 'immutable_datetime', 'started_at' => 'immutable_datetime', 'completed_at' => 'immutable_datetime', 'extension_wait_seconds' => 'integer', 'attempt_number' => 'integer', 'retry_root_id' => 'integer'];
    }
}
