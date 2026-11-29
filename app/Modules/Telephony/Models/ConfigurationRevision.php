<?php

declare(strict_types=1);

namespace App\Modules\Telephony\Models;

use Illuminate\Database\Eloquent\Model;

class ConfigurationRevision extends Model
{
    protected $table = 'telephony_configuration_revisions';

    protected $fillable = ['revision', 'manifest'];

    protected function casts(): array
    {
        return ['manifest' => 'array'];
    }
}
