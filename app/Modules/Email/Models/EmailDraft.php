<?php

declare(strict_types=1);

namespace App\Modules\Email\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EmailDraft extends Model
{
    protected $table = 'unit_email_drafts';

    protected $guarded = [];

    protected $hidden = ['message_id'];

    protected function casts(): array
    {
        return ['recipients' => 'array', 'revision' => 'integer', 'sent_copy_saved' => 'boolean', 'submitted_at' => 'immutable_datetime', 'sent_at' => 'immutable_datetime'];
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(EmailAccount::class, 'account_id');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(EmailAttachment::class, 'draft_id');
    }
}
