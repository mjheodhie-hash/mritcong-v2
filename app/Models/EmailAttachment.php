<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmailAttachment extends MritcongModel
{
    protected $table = 'email_attachments';

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'email_message_id' => 'integer',
            'file_size_bytes' => 'integer',
            'created_at' => 'immutable_datetime',
        ];
    }

    public function emailMessage(): BelongsTo
    {
        return $this->belongsTo(EmailMessage::class, 'email_message_id', 'id');
    }
}
