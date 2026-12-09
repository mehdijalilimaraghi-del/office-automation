<?php

declare(strict_types=1);

namespace App\Modules\Email\Models;

use App\Core\Departments\Models\Department;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmailAccount extends Model
{
    protected $table = 'unit_email_accounts';

    protected $guarded = [];

    protected $hidden = ['imap_password', 'smtp_password'];

    protected function casts(): array
    {
        return ['imap_password' => 'encrypted', 'smtp_password' => 'encrypted', 'last_inbox_uid' => 'integer', 'last_polled_at' => 'immutable_datetime', 'is_active' => 'boolean', 'imap_port' => 'integer', 'smtp_port' => 'integer'];
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }
}
