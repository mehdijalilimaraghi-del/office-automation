<?php

declare(strict_types=1);

namespace App\Modules\Email\Models;

use Illuminate\Database\Eloquent\Model;

class EmailAttachment extends Model
{
    protected $table = 'unit_email_attachments';

    protected $guarded = [];

    protected $hidden = ['path'];

    protected function casts(): array
    {
        return ['draft_id' => 'integer', 'size' => 'integer'];
    }
}
