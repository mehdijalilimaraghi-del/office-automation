<?php

namespace App\Modules\Intelligence\Models;

use Illuminate\Database\Eloquent\Model;

class IdentityLink extends Model
{
    protected $table = 'identity_links';

    protected $guarded = ['id'];

    protected $attributes = ['revision' => 1, 'is_active' => true];

    protected $hidden = ['subject', 'subject_hash'];

    protected function casts(): array
    {
        return ['provider_id' => 'integer', 'user_id' => 'integer', 'subject' => 'encrypted', 'is_active' => 'boolean', 'revision' => 'integer'];
    }
}
