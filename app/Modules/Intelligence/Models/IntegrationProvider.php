<?php

namespace App\Modules\Intelligence\Models;

use Illuminate\Database\Eloquent\Model;

class IntegrationProvider extends Model
{
    protected $table = 'integration_providers';

    protected $guarded = ['id'];

    protected $attributes = ['revision' => 1, 'is_active' => false, 'supports_idempotency' => false];

    protected $hidden = ['secrets'];

    protected function casts(): array
    {
        return ['owner_id' => 'integer', 'configuration' => 'array', 'secrets' => 'encrypted:array', 'is_active' => 'boolean', 'supports_idempotency' => 'boolean', 'revision' => 'integer', 'last_tested_at' => 'datetime'];
    }
}
