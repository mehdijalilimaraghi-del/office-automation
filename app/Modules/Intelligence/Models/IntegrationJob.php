<?php

namespace App\Modules\Intelligence\Models;

use App\Modules\Planning\Casts\UtcMeetingTime;
use Illuminate\Database\Eloquent\Model;

class IntegrationJob extends Model
{
    protected $table = 'integration_jobs';

    protected $guarded = ['id'];

    protected $attributes = ['status' => 'queued', 'attempts' => 0];

    protected $hidden = ['payload', 'lease_token', 'fingerprint', 'idempotency_key'];

    protected function casts(): array
    {
        return ['provider_id' => 'integer', 'owner_id' => 'integer', 'provider_revision' => 'integer', 'payload' => 'encrypted:array', 'attempts' => 'integer', 'email_draft_id' => 'integer', 'next_at' => UtcMeetingTime::class, 'lease_until' => UtcMeetingTime::class, 'finished_at' => UtcMeetingTime::class];
    }
}
